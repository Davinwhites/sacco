<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Members\MemberPortalSetupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MemberPortalAccountController extends Controller
{
    public function store(Request $request, Member $member, MemberPortalSetupService $setup): RedirectResponse
    {
        $data = $request->validate([
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')
                    ->where('tenant_id', $request->user()->tenant_id)
                    ->where('role', 'member'),
            ],
            'current_password' => ['required', 'current_password'],
        ]);

        DB::transaction(function () use ($data, $member, $request, $setup): void {
            $lockedMember = Member::query()->lockForUpdate()->findOrFail($member->id);
            if ($lockedMember->status !== 'active') {
                throw ValidationException::withMessages([
                    'member' => 'A portal account can only be created for an active member.',
                ]);
            }
            if ($lockedMember->portalUser()->exists()) {
                throw ValidationException::withMessages([
                    'member' => 'This member already has a portal account.',
                ]);
            }

            $user = new User;
            $user->forceFill([
                'tenant_id' => $lockedMember->tenant_id,
                'name' => $lockedMember->full_name,
                'email' => $data['email'],
                'password' => Str::random(64),
                'role' => 'member',
                'is_active' => true,
                'member_id' => $lockedMember->id,
                'password_setup_required' => true,
            ])->save();

            app(AuditLogger::class)->log(
                'member.portal_account.created',
                (int) $request->user()->id,
                User::class,
                (int) $user->id,
                $lockedMember->member_no,
                after: ['email' => $user->email, 'member_no' => $lockedMember->member_no],
            );
            $setup->issue($user, (int) $request->user()->id);
        });

        $response = redirect()->route('members.show', $member)
            ->with('status', 'Member portal account created. The one-time PIN setup notification was processed.');
        if (config('mail.default') === 'log') {
            $response->with('mail_notice', 'Local mail is set to log-only: the member has not received an email. Configure an email provider before onboarding real members; this setup link is in the application log.');
        }

        return $response;
    }

    public function resendSetupLink(Request $request, Member $member, MemberPortalSetupService $setup): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $user = $member->portalUser()->where('tenant_id', $request->user()->tenant_id)->firstOrFail();
        abort_unless($user->password_setup_required, 422);

        DB::transaction(function () use ($setup, $user, $request): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $setup->issue($lockedUser, (int) $request->user()->id);
        });

        app(AuditLogger::class)->log(
            'member.portal_setup_link.resent',
            (int) $request->user()->id,
            User::class,
            (int) $user->id,
            $member->member_no,
        );

        $response = redirect()->route('members.show', $member)
            ->with('status', 'A fresh one-time PIN setup notification was processed.');
        if (config('mail.default') === 'log') {
            $response->with('mail_notice', 'Local mail is set to log-only: the member has not received an email. Configure an email provider before onboarding real members; this setup link is in the application log.');
        }

        return $response;
    }

    public function update(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
            'current_password' => ['required', 'current_password'],
        ]);
        $portalUser = $member->portalUser()->where('tenant_id', $request->user()->tenant_id)->firstOrFail();

        DB::transaction(function () use ($data, $member, $portalUser, $request): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($portalUser->id);
            $before = ['is_active' => $lockedUser->is_active];
            $lockedUser->forceFill(['is_active' => (bool) $data['is_active']])->save();
            if (! $lockedUser->is_active) {
                DB::table('member_trusted_devices')->where('user_id', $lockedUser->id)
                    ->update(['revoked_at' => now(), 'updated_at' => now()]);
                DB::table('member_login_challenges')->where('user_id', $lockedUser->id)
                    ->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);
            }
            if (! $lockedUser->is_active && $lockedUser->password_setup_required) {
                DB::table('member_access_setup_tokens')->where('user_id', $lockedUser->id)
                    ->whereNull('used_at')->update(['used_at' => now()]);
            }

            app(AuditLogger::class)->log(
                'member.portal_account.updated',
                (int) $request->user()->id,
                User::class,
                (int) $lockedUser->id,
                $member->member_no,
                before: $before,
                after: ['is_active' => $lockedUser->is_active],
            );
        });

        return redirect()->route('members.show', $member)->with('status', 'Member portal access updated.');
    }
}
