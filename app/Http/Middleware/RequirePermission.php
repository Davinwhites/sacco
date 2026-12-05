<?php

namespace App\Http\Middleware;

use App\Domain\Security\PermissionMatrix;
use Closure;
use Illuminate\Http\Request;

/** Usage: Route::post(...)->middleware('permission:savings.deposit'). Register alias 'permission' in bootstrap/app.php. */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        $user = $request->user();
        if (! $user || ! $user->is_active || ! PermissionMatrix::can($user->role, $permission)) {
            abort(403);
        }

        return $next($request);
    }
}
