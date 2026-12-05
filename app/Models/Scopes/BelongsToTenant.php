<?php

namespace App\Models\Scopes;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            $user = Auth::user();
            if ($user?->tenant_id !== null) {
                $model->setAttribute('tenant_id', $user->tenant_id);

                return;
            }

            if (app()->environment('testing')) {
                $model->setAttribute('tenant_id', Tenant::query()->where('code', 'ASIFIWE')->value('id'));
            }
        });
    }
}

final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        if ($user->role === 'platform_admin') {
            $builder->whereRaw('1 = 0');

            return;
        }

        if ($user->tenant_id === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('tenant_id'), $user->tenant_id);
    }
}
