<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\PrivilegedLoginCodeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PrivilegedLoginChallengeService
{
    private const SESSION_KEY = 'privileged_login_challenge';
    private const REMEMBER_KEY = 'privileged_login_remember';
    private const MFA_ROLES = ['platform_admin', 'system_admin', 'accountant', 'credit_approver'];

    public function requiresMfa(User $user): bool
    {
        return $user->is_active && in_array($user->role, self::MFA_ROLES, true);
    }

    public function begin(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        $key = $this->rateLimitKey($user);
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return redirect()->back()->withErrors([
                'email' => 'A verification code cannot be sent right now. Try again later.',
            ]);
        }

        RateLimiter::hit($key, 900);
        $this->issue($request, $user, $remember);

        return redirect()->route('privileged.login-code.show')
            ->with('status', 'A verification code has been sent to the email address on your staff account.');
    }

    public function currentChallenge(Request $request): ?object
    {
        $token = $request->session()->get(self::SESSION_KEY);
        if (! is_string($token) || $token === '') {
            return null;
        }

        return DB::table('privileged_login_challenges as challenges')
            ->join('users', 'users.id', '=', 'challenges.user_id')
            ->where('challenges.token_hash', hash('sha256', $token))
            ->whereNull('challenges.used_at')
            ->where('challenges.expires_at', '>', now())
            ->where('challenges.user_agent_hash', $this->userAgentHash($request))
            ->where('users.is_active', true)
            ->whereIn('users.role', self::MFA_ROLES)
            ->select(['challenges.user_id', 'users.email'])
            ->first();
    }

    public function verify(Request $request, string $code): ?User
    {
        $token = $request->session()->get(self::SESSION_KEY);
        if (! is_string($token) || $token === '') {
            return null;
        }

        $tokenHash = hash('sha256', $token);
        $user = DB::transaction(function () use ($request, $code, $tokenHash): ?User {
            $challenge = DB::table('privileged_login_challenges')
                ->where('token_hash', $tokenHash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $challenge || ! hash_equals($challenge->user_agent_hash, $this->userAgentHash($request))) {
                return null;
            }

            if (! Hash::check($code, $challenge->code_hash)) {
                $attempts = $challenge->attempts + 1;
                DB::table('privileged_login_challenges')->where('id', $challenge->id)->update([
                    'attempts' => $attempts,
                    'used_at' => $attempts >= 5 ? now() : null,
                    'updated_at' => now(),
                ]);

                return null;
            }

            DB::table('privileged_login_challenges')->where('id', $challenge->id)->update([
                'used_at' => now(),
                'updated_at' => now(),
            ]);

            $user = User::query()->whereKey($challenge->user_id)->where('is_active', true)->first();

            return $user && $this->requiresMfa($user) ? $user : null;
        });

        if (! $user) {
            return null;
        }

        $remember = (bool) $request->session()->pull(self::REMEMBER_KEY, false);
        $request->session()->forget(self::SESSION_KEY);
        RateLimiter::clear($this->rateLimitKey($user));
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    public function resend(Request $request): RedirectResponse
    {
        $challenge = $this->currentChallenge($request);
        if (! $challenge) {
            $request->session()->forget([self::SESSION_KEY, self::REMEMBER_KEY]);

            return redirect()->route('home')->withErrors([
                'code' => 'This sign-in challenge is no longer valid. Sign in again to request a new code.',
            ]);
        }

        $user = User::query()->whereKey($challenge->user_id)->where('is_active', true)->firstOrFail();
        $key = $this->rateLimitKey($user);
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return redirect()->route('privileged.login-code.show')->withErrors([
                'code' => 'Too many verification codes have been requested. Try again later.',
            ]);
        }

        RateLimiter::hit($key, 900);
        $remember = (bool) $request->session()->get(self::REMEMBER_KEY, false);
        $this->issue($request, $user, $remember);

        return redirect()->route('privileged.login-code.show')
            ->with('status', 'A new verification code has been sent to your staff email address.');
    }

    public function cancel(Request $request): void
    {
        $token = $request->session()->get(self::SESSION_KEY);
        if (is_string($token) && $token !== '') {
            DB::table('privileged_login_challenges')
                ->where('token_hash', hash('sha256', $token))
                ->whereNull('used_at')
                ->update(['used_at' => now(), 'updated_at' => now()]);
        }

        $request->session()->forget([self::SESSION_KEY, self::REMEMBER_KEY]);
    }

    private function issue(Request $request, User $user, bool $remember): void
    {
        $code = (string) random_int(100000, 999999);
        $token = Str::random(64);

        DB::transaction(function () use ($user, $code, $token, $request): void {
            DB::table('privileged_login_challenges')->where('user_id', $user->id)
                ->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);
            DB::table('privileged_login_challenges')->insert([
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'code_hash' => Hash::make($code),
                'user_agent_hash' => $this->userAgentHash($request),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(5),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $token);
        $request->session()->put(self::REMEMBER_KEY, $remember);
        $user->notify(new PrivilegedLoginCodeNotification($code));
    }

    private function rateLimitKey(User $user): string
    {
        return 'privileged-login-code:'.$user->id;
    }

    private function userAgentHash(Request $request): string
    {
        return hash('sha256', (string) $request->userAgent());
    }
}
