<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Auth\PrivilegedLoginChallengeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('platform.login');
    }

    public function login(Request $request, PrivilegedLoginChallengeService $challenges): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $user = User::query()->where('email', $credentials['email'])
            ->where('role', 'platform_admin')->whereNull('tenant_id')->first();

        if (! $user || ! $user->is_active || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'These platform administrator credentials could not be verified.',
            ]);
        }

        return $challenges->begin($request, $user, $request->boolean('remember'));
    }
}
