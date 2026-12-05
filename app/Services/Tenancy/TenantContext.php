<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use LogicException;

final class TenantContext
{
    public function id(): int
    {
        $tenantId = Auth::user()?->tenant_id;
        if ($tenantId !== null) {
            return (int) $tenantId;
        }

        if (app()->environment('testing')) {
            $testTenantId = Tenant::query()->where('code', 'ASIFIWE')->value('id');
            if ($testTenantId !== null) {
                return (int) $testTenantId;
            }
        }

        throw new LogicException('An active SACCO tenant context is required.');
    }
}
