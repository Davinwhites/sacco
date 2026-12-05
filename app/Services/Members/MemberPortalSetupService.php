<?php

namespace App\Services\Members;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MemberAccessSetupNotification;
use App\Support\CanonicalUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MemberPortalSetupService
{
    public function issue(User $user, ?int $createdBy): void
    {
        abort_unless($user->role === 'member' && $user->is_active && $user->password_setup_required, 422);

        $tenant = Tenant::query()->whereKey($user->tenant_id)->where('is_active', true)->firstOrFail();
        $token = Str::random(64);

        DB::table('member_access_setup_tokens')
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        DB::table('member_access_setup_tokens')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(48),
            'created_by' => $createdBy,
            'created_at' => now(),
        ]);

        $user->notify(
            new MemberAccessSetupNotification(
                app(CanonicalUrl::class)->route('member.setup.show', ['token' => $token]),
                $tenant->name,
                $tenant->code,
            ),
        );
    }
}
