<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditLogger;
use App\Rules\MemberPin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountSecurityController extends Controller
{
    public function edit(): View
    {
        return view('account.security');
    }

    public function update(Request $request): RedirectResponse
    {
        $isMember = $request->user()->role === 'member';
        $data = $isMember
            ? $request->validate([
                'current_pin' => ['required', 'digits:6'],
                'pin' => ['required', 'confirmed', 'digits:6', new MemberPin($request->user()->member?->member_no)],
            ])
            : $request->validate([
                'current_password' => ['required', 'current_password'],
                'password' => ['required', 'string', 'confirmed', 'min:12'],
            ]);
        $currentCredential = $isMember ? $data['current_pin'] : $data['current_password'];
        $newCredential = $isMember ? $data['pin'] : $data['password'];
        if (($isMember && ! Hash::check($currentCredential, $request->user()->password))
            || Hash::check($newCredential, $request->user()->password)) {
            throw ValidationException::withMessages([
                ($isMember ? 'current_pin' : 'password') => $isMember
                    ? 'Your current PIN is incorrect or the new PIN is the same as the current PIN.'
                    : 'Choose a new password that is different from your current password.',
            ]);
        }

        DB::transaction(function () use ($request, $newCredential, $isMember): void {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $user->forceFill([
                'password' => $newCredential,
                'remember_token' => Str::random(60),
            ])->save();

            if ($isMember) {
                DB::table('member_trusted_devices')->where('user_id', $user->id)
                    ->update(['revoked_at' => now(), 'updated_at' => now()]);
                DB::table('member_login_challenges')->where('user_id', $user->id)
                    ->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);
            }
            DB::table('privileged_login_challenges')->where('user_id', $user->id)
                ->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);

            if (config('session.driver') === 'database') {
                DB::table(config('session.table'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            }

            if ($user->tenant_id !== null) {
                app(AuditLogger::class)->log(
                    $isMember ? 'member.portal_pin.changed' : 'user.password.changed',
                    (int) $user->id,
                    get_class($user),
                    (int) $user->id,
                    $user->email,
                    tenantId: (int) $user->tenant_id,
                );
            } else {
                app(AuditLogger::class)->logPlatform(
                    'user.password.changed',
                    (int) $user->id,
                    get_class($user),
                    (int) $user->id,
                    $user->email,
                );
            }
        });

        $request->session()->put(
            'password_hash_'.Auth::getDefaultDriver(),
            Auth::guard()->hashPasswordForCookie($request->user()->fresh()->getAuthPassword()),
        );
        $request->session()->regenerate();

        return redirect()->route('account.security.edit')->with('status', 'Your password has been updated.');
    }
}
