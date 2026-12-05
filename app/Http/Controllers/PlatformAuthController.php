<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('platform.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $user = User::query()->where('email', $credentials['email'])
            ->where('role', 'platform_admin')->whereNull('tenant_id')->first();

        if (! $user || ! $user->is_active
            || ! Auth::attempt($credentials + ['role' => 'platform_admin', 'tenant_id' => null], $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'These platform administrator credentials could not be verified.',
            ]);
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('platform.tenants.index');
    }
}
