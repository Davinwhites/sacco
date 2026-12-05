<?php

namespace App\Http\Controllers;

use App\Services\Auth\PrivilegedLoginChallengeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PrivilegedLoginController extends Controller
{
    public function show(Request $request, PrivilegedLoginChallengeService $challenges): View|RedirectResponse
    {
        $challenge = $challenges->currentChallenge($request);
        if (! $challenge) {
            return redirect()->route('home')->withErrors([
                'code' => 'This sign-in challenge is no longer valid. Sign in again to request a new code.',
            ]);
        }

        return view('auth.privileged-login-code', [
            'emailHint' => $this->maskEmail($challenge->email),
        ]);
    }

    public function verify(Request $request, PrivilegedLoginChallengeService $challenges): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $challenges->verify($request, $data['code']);
        if (! $user) {
            throw ValidationException::withMessages([
                'code' => 'The code is incorrect, expired, or no longer valid. Request a new code and try again.',
            ]);
        }

        return redirect()->route($user->role === 'platform_admin' ? 'platform.tenants.index' : 'dashboard');
    }

    public function resend(Request $request, PrivilegedLoginChallengeService $challenges): RedirectResponse
    {
        return $challenges->resend($request);
    }

    public function cancel(Request $request, PrivilegedLoginChallengeService $challenges): RedirectResponse
    {
        $challenges->cancel($request);

        return redirect()->route('home');
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).str_repeat('*', max(mb_strlen($name) - 1, 2)).'@'.$domain;
    }
}
