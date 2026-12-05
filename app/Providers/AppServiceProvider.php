<?php

namespace App\Providers;

use App\Domain\Security\PermissionMatrix;
use App\Models\User;
use App\Support\CanonicalUrl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        TrustProxies::flushState();
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        if (config('app.trusted_proxies')) {
            TrustProxies::at(config('app.trusted_proxies'));
        }
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        ResetPassword::createUrlUsing(
            fn (User $user, string $token): string => app(CanonicalUrl::class)->route(
                'password.reset',
                ['token' => $token, 'email' => $user->getEmailForPasswordReset()],
            ),
        );

        $permissions = array_unique(array_merge(...array_values(PermissionMatrix::MATRIX)));

        foreach ($permissions as $permission) {
            Gate::define(
                $permission,
                fn (User $user): bool => PermissionMatrix::can($user->role, $permission),
            );
        }
    }
}
