<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->role !== 'platform_admin' && $user->tenant_id, 403);

        $tenant = Tenant::query()->whereKey($user->tenant_id)->where('is_active', true)->first();
        if (! $tenant) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('home')->withErrors([
                'email' => 'This SACCO account is unavailable. Contact the platform administrator.',
            ]);
        }

        view()->share('activeTenant', $tenant);

        return $next($request);
    }
}
