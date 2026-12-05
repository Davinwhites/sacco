<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\MemberLoginCodeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MemberPinAuthController extends Controller
{
    private const DEVICE_COOKIE = 'sacco_member_device';
    private const CHALLENGE_SESSION_KEY = 'member_login_challenge';
    private const DEVICE_TRUST_DAYS = 90;

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'member_number' => ['required', 'string', 'max:30'],
            'pin' => ['required', 'digits:6'],
        ]);
        $memberNumber = strtoupper(trim($data['member_number']));
        $limiterKey = $this->limiterKey($memberNumber, $request->ip());

        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            throw ValidationException::withMessages([
                'member_number' => 'Sign-in could not be completed. Wait a minute before trying again.',
            ]);
        }

        $matches = DB::table('users')
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'users.member_id')
                    ->on('members.tenant_id', '=', 'users.tenant_id');
            })
            ->join('tenants', 'tenants.id', '=', 'users.tenant_id')
            ->where('members.member_no', $memberNumber)
            ->where('members.status', 'active')
            ->where('users.role', 'member')
            ->where('users.is_active', true)
            ->where('users.password_setup_required', false)
            ->whereNotNull('users.email_verified_at')
            ->where('tenants.is_active', true)
            ->get([
                'users.id',
                'users.tenant_id',
                'users.password',
                'users.email',
            ]);

        $userRecord = $matches->count() === 1 ? $matches->first() : null;
        if (! $userRecord || ! Hash::check($data['pin'], $userRecord->password)) {
            if (! $userRecord) {
                Hash::check($data['pin'], Hash::make('000000'));
            }
            RateLimiter::hit($limiterKey, 60);
            throw ValidationException::withMessages([
                'member_number' => 'The member number or PIN is incorrect, or member setup is incomplete.',
            ]);
        }

        RateLimiter::clear($limiterKey);
        $user = User::query()->whereKey($userRecord->id)->where('tenant_id', $userRecord->tenant_id)->firstOrFail();
        $userAgentHash = $this->userAgentHash($request);
        $deviceCookie = $request->cookie(self::DEVICE_COOKIE);
        $trustedDevice = is_string($deviceCookie) && $deviceCookie !== ''
            ? DB::table('member_trusted_devices')
                ->where('user_id', $user->id)
                ->where('token_hash', hash('sha256', $deviceCookie))
                ->where('user_agent_hash', $userAgentHash)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->first()
            : null;

        if ($trustedDevice) {
            DB::table('member_trusted_devices')->where('id', $trustedDevice->id)
                ->update(['last_used_at' => now(), 'updated_at' => now()]);

            return $this->signIn($request, $user);
        }

        $otpLimiterKey = 'member-otp:'.$user->id;
        if (RateLimiter::tooManyAttempts($otpLimiterKey, 3)) {
            throw ValidationException::withMessages([
                'member_number' => 'A verification code cannot be sent right now. Try again later.',
            ]);
        }
        RateLimiter::hit($otpLimiterKey, 900);
        $challenge = $this->issueChallenge($user, $request, $userAgentHash);
        $request->session()->regenerate();
        $request->session()->put(self::CHALLENGE_SESSION_KEY, $challenge['token']);

        return redirect()->route('member.login-code.show')
            ->with('status', 'A verification code has been sent to the email address verified for your member account.');
    }

    public function showCode(Request $request): View|RedirectResponse
    {
        $challenge = $this->currentChallenge($request);
        if (! $challenge) {
            return redirect()->route('home')->withErrors([
                'member_number' => 'Sign in with your member number and PIN to request a new verification code.',
            ]);
        }

        return view('auth.member-login-code', [
            'emailHint' => $this->maskEmail($challenge->email),
        ]);
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $challengeToken = $request->session()->get(self::CHALLENGE_SESSION_KEY);
        $challengeHash = is_string($challengeToken) ? hash('sha256', $challengeToken) : '';

        $result = DB::transaction(function () use ($challengeHash, $data, $request): ?array {
            $challenge = DB::table('member_login_challenges')
                ->where('token_hash', $challengeHash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $challenge || ! hash_equals($challenge->user_agent_hash, $this->userAgentHash($request))) {
                return null;
            }

            if (! Hash::check($data['code'], $challenge->code_hash)) {
                $attempts = $challenge->attempts + 1;
                DB::table('member_login_challenges')->where('id', $challenge->id)->update([
                    'attempts' => $attempts,
                    'used_at' => $attempts >= 5 ? now() : null,
                    'updated_at' => now(),
                ]);

                return null;
            }

            DB::table('member_login_challenges')->where('id', $challenge->id)->update([
                'used_at' => now(),
                'updated_at' => now(),
            ]);
            $user = User::query()->whereKey($challenge->user_id)
                ->where('role', 'member')
                ->where('is_active', true)
                ->where('password_setup_required', false)
                ->whereNotNull('email_verified_at')
                ->whereHas('member', fn ($query) => $query->where('status', 'active'))
                ->first();

            return $user ? ['user' => $user] : null;
        });

        if (! $result) {
            throw ValidationException::withMessages([
                'code' => 'The code is incorrect, expired, or no longer valid. Request a new code and try again.',
            ]);
        }

        $user = $result['user'];
        $deviceToken = Str::random(64);
        $expiresAt = now()->addDays(self::DEVICE_TRUST_DAYS);
        DB::table('member_trusted_devices')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $deviceToken),
            'user_agent_hash' => $this->userAgentHash($request),
            'expires_at' => $expiresAt,
            'last_used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $request->session()->forget(self::CHALLENGE_SESSION_KEY);

        return $this->signIn($request, $user)->withCookie(cookie(
            self::DEVICE_COOKIE,
            $deviceToken,
            self::DEVICE_TRUST_DAYS * 24 * 60,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'strict',
        ));
    }

    public function resendCode(Request $request): RedirectResponse
    {
        $challenge = $this->currentChallenge($request);
        if (! $challenge) {
            return redirect()->route('home')->withErrors([
                'member_number' => 'Sign in with your member number and PIN to request a new verification code.',
            ]);
        }
        $key = 'member-otp:'.$challenge->user_id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages([
                'code' => 'Too many codes have been requested. Try again later.',
            ]);
        }

        RateLimiter::hit($key, 900);
        $issued = $this->issueChallenge(
            User::query()->whereKey($challenge->user_id)->firstOrFail(),
            $request,
            $this->userAgentHash($request),
        );
        $request->session()->put(self::CHALLENGE_SESSION_KEY, $issued['token']);

        return redirect()->route('member.login-code.show')
            ->with('status', 'A new verification code has been sent to your verified email address.');
    }

    private function issueChallenge(User $user, Request $request, string $userAgentHash): array
    {
        $code = (string) random_int(100000, 999999);
        $token = Str::random(64);
        DB::table('member_login_challenges')->where('user_id', $user->id)
            ->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);
        DB::table('member_login_challenges')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'code_hash' => Hash::make($code),
            'user_agent_hash' => $userAgentHash,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user->notify(new MemberLoginCodeNotification($code));

        return ['token' => $token];
    }

    private function currentChallenge(Request $request): ?object
    {
        $token = $request->session()->get(self::CHALLENGE_SESSION_KEY);
        if (! is_string($token) || $token === '') {
            return null;
        }

        return DB::table('member_login_challenges')
            ->join('users', 'users.id', '=', 'member_login_challenges.user_id')
            ->where('member_login_challenges.token_hash', hash('sha256', $token))
            ->whereNull('member_login_challenges.used_at')
            ->where('member_login_challenges.expires_at', '>', now())
            ->where('member_login_challenges.user_agent_hash', $this->userAgentHash($request))
            ->where('users.is_active', true)
            ->select(['member_login_challenges.user_id', 'users.email'])
            ->first();
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        Auth::login($user);
        $request->session()->forget(self::CHALLENGE_SESSION_KEY);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('portal.home');
    }

    private function limiterKey(string $memberNumber, ?string $ip): string
    {
        return 'member-pin:'.hash_hmac('sha256', $memberNumber.'|'.($ip ?? ''), (string) config('app.key'));
    }

    private function userAgentHash(Request $request): string
    {
        return hash('sha256', (string) $request->userAgent());
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($name, 0, 1);

        return $visible.str_repeat('*', max(mb_strlen($name) - 1, 2)).'@'.$domain;
    }
}
