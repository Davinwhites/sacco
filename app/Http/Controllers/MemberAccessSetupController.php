<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\MemberPin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MemberAccessSetupController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $setup = $this->findValidSetup($token);

        return view('auth.member-setup', [
            'token' => $token,
            'email' => $setup->email,
            'tenantCode' => $setup->tenant_code,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'pin' => ['required', 'confirmed', 'digits:6', new MemberPin],
        ]);

        DB::transaction(function () use ($token, $data): void {
            $setup = $this->findValidSetup($token, true);
            $user = User::withoutGlobalScopes()->whereKey($setup->user_id)->where('tenant_id', $setup->tenant_id)
                ->lockForUpdate()->firstOrFail();
            abort_unless($user->role === 'member' && $user->is_active && $user->password_setup_required, 403);

            $user->forceFill([
                'password' => Hash::make($data['pin']),
                'password_setup_required' => false,
                'email_verified_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('member_access_setup_tokens')->where('user_id', $user->id)
                ->whereNull('used_at')->update(['used_at' => now()]);

            DB::table('audit_logs')->insert([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'action' => 'member.portal_pin.initialized',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'reference' => $user->email,
                'after' => json_encode(['password_setup_required' => false]),
                'created_at' => now(),
            ]);
        });

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with(
            'status',
            'Your PIN is set. Sign in with your member number and PIN.',
        );
    }

    private function findValidSetup(string $token, bool $lock = false): object
    {
        $query = DB::table('member_access_setup_tokens')
            ->join('users', function ($join): void {
                $join->on('users.id', '=', 'member_access_setup_tokens.user_id')
                    ->on('users.tenant_id', '=', 'member_access_setup_tokens.tenant_id');
            })
            ->join('tenants', 'tenants.id', '=', 'member_access_setup_tokens.tenant_id')
            ->where('member_access_setup_tokens.token_hash', hash('sha256', $token))
            ->whereNull('member_access_setup_tokens.used_at')
            ->where('member_access_setup_tokens.expires_at', '>', now())
            ->where('users.role', 'member')
            ->where('users.is_active', true)
            ->where('users.password_setup_required', true)
            ->where('tenants.is_active', true)
            ->select([
                'member_access_setup_tokens.id as setup_id',
                'member_access_setup_tokens.user_id',
                'member_access_setup_tokens.tenant_id',
                'users.email',
                'tenants.code as tenant_code',
            ]);

        if ($lock) {
            $query->lockForUpdate();
        }

        $setup = $query->first();
        if (! $setup) {
            throw ValidationException::withMessages([
                'token' => 'This password setup link is invalid, expired, or already used. Ask SACCO staff to send a new one.',
            ]);
        }

        return $setup;
    }
}
