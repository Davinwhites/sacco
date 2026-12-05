<?php

namespace App\Http\Controllers;

use App\Domain\Security\PermissionMatrix;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\MemberPin;
use App\Services\Auth\PrivilegedLoginChallengeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const PASSWORD_RESET_REQUEST_STATUS = 'If an account exists for that email address, password reset instructions will be sent.';

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function showSystemAdminLogin(): View
    {
        return view('auth.system-admin-login');
    }

    public function staffLogin(Request $request, PrivilegedLoginChallengeService $challenges): RedirectResponse
    {
        return $this->authenticate($request, 'staff', $challenges);
    }

    public function systemAdminLogin(Request $request, PrivilegedLoginChallengeService $challenges): RedirectResponse
    {
        return $this->authenticate($request, 'system_admin', $challenges);
    }

    private function authenticate(
        Request $request,
        string $audience,
        PrivilegedLoginChallengeService $challenges,
    ): RedirectResponse
    {
        $credentials = $request->validate([
            'tenant_code' => ['required', 'string', 'max:24'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $tenant = Tenant::query()->where('code', strtoupper($credentials['tenant_code']))
            ->where('is_active', true)->first();
        $staffRoles = array_values(array_diff(array_keys(PermissionMatrix::MATRIX), ['system_admin', 'member']));
        $users = $tenant ? User::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', $credentials['email'])
            ->where('is_active', true)
            ->when($audience === 'system_admin', fn ($query) => $query->where('role', 'system_admin'))
            ->when($audience === 'staff', fn ($query) => $query->whereIn('role', $staffRoles))
            ->get() : collect();
        $matches = $users->filter(fn (User $candidate): bool => Hash::check($credentials['password'], $candidate->password));

        if ($matches->count() !== 1) {
            throw ValidationException::withMessages([
                'email' => 'These credentials could not be verified.',
            ]);
        }

        $user = $matches->first();
        if ($challenges->requiresMfa($user)) {
            return $challenges->begin($request, $user, $request->boolean('remember'));
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        $role = $request->user()?->role;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route(match ($role) {
            'member' => 'home',
            'platform_admin' => 'platform.login',
            'system_admin' => 'system-admin.login',
            default => 'staff.login',
        });
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        if (User::query()->where('email', $data['email'])->count() > 1) {
            return back()->with('status', self::PASSWORD_RESET_REQUEST_STATUS);
        }

        Password::sendResetLink($request->only('email'));

        return back()->with('status', self::PASSWORD_RESET_REQUEST_STATUS);
    }

    public function showResetPassword(Request $request, string $token): View
    {
        $email = $request->query('email');
        $user = is_string($email) ? User::query()->where('email', $email)->first() : null;

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $email,
            'isMemberPin' => $user?->role === 'member',
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $base = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
        ]);
        $matchingUsers = User::query()->where('email', $base['email'])->get();
        if ($matchingUsers->count() > 1) {
            throw ValidationException::withMessages([
                'email' => 'This email is linked to multiple role-specific accounts. Sign in and use Password & security, or contact your administrator.',
            ]);
        }
        $user = $matchingUsers->first();
        $credentials = $base;
        if ($user?->role === 'member') {
            $pin = $request->validate([
                'pin' => ['required', 'confirmed', 'digits:6', new MemberPin($user->member?->member_no)],
            ])['pin'];
            $credentials['password'] = $pin;
        } else {
            $credentials['password'] = $request->validate([
                'password' => ['required', 'confirmed', 'min:12'],
            ])['password'];
        }

        $status = Password::reset($credentials, function (User $user, string $password): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            if ($user->role === 'member') {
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
                    ->delete();
            }
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => __($status)]);
        }

        return redirect()->route('home')->with('status', __($status));
    }
}
