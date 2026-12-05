<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PrivilegedLoginCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_login_requires_a_valid_organization_code_and_restricts_dashboard_data(): void
    {
        Notification::fake();
        $tenantA = Tenant::query()->where('code', 'ASIFIWE')->firstOrFail();
        $tenantB = Tenant::query()->create([
            'code' => 'OTHER',
            'name' => 'Other SACCO',
            'currency' => 'UGX',
        ]);
        $userA = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'email' => 'staff-a@example.test',
            'role' => 'system_admin',
            'password' => Hash::make('correct-password'),
            'is_active' => true,
        ]);
        $userB = User::factory()->create([
            'tenant_id' => $tenantB->id,
            'email' => 'staff-b@example.test',
            'role' => 'system_admin',
            'password' => Hash::make('correct-password'),
            'is_active' => true,
        ]);
        Member::query()->forceCreate([
            'tenant_id' => $tenantA->id,
            'member_no' => 'A-001',
            'full_name' => 'Tenant A Member',
            'joined_at' => now()->toDateString(),
            'status' => 'active',
        ]);
        Member::query()->forceCreate([
            'tenant_id' => $tenantB->id,
            'member_no' => 'B-001',
            'full_name' => 'Tenant B Member',
            'joined_at' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'OTHER',
            'email' => 'staff-a@example.test',
            'password' => 'correct-password',
        ])->assertSessionHasErrors('email');

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'asifiwe',
            'email' => 'staff-a@example.test',
            'password' => 'correct-password',
        ])->assertRedirect(route('privileged.login-code.show'));
        $code = Notification::sent($userA, PrivilegedLoginCodeNotification::class)->first()->code;
        $this->post(route('privileged.login-code.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard'));

        $this->actingAs($userA);
        $this->assertTrue((new Member)->hasGlobalScope(TenantScope::class));
        $this->assertSame($tenantA->id, auth()->user()->tenant_id);
        $this->assertSame([$tenantA->id], Member::query()->getBindings());
        $this->assertSame(['A-001'], Member::query()->pluck('member_no')->all());
        $this->get(route('staff.index'))->assertOk()
            ->assertSee('staff-a@example.test')
            ->assertDontSee('staff-b@example.test');
        $this->patch(route('staff.update', $userB), [
            'role' => 'registrar',
            'is_active' => '1',
            'current_password' => 'correct-password',
        ])->assertNotFound();
        $this->assertNotNull($userA->fresh());
    }

    public function test_platform_admin_can_provision_a_tenant_and_cannot_open_tenant_workflows(): void
    {
        $platformAdmin = User::factory()->create([
            'tenant_id' => null,
            'role' => 'platform_admin',
            'email' => 'platform@example.test',
            'is_active' => true,
        ]);

        $this->actingAs($platformAdmin)
            ->get(route('dashboard'))
            ->assertRedirect(route('platform.tenants.index'));

        $this->get(route('members.index'))->assertForbidden();
        $this->actingAs($platformAdmin);
        $this->assertSame('platform_admin', auth()->user()->role);
        $this->assertNull(auth()->user()->tenant_id);
        $this->assertTrue(auth()->user()->is_active);
        $this->get(route('platform.tenants.index'))->assertOk();

        $response = $this->post(route('platform.tenants.store'), [
            'code' => 'NEW_SACCO',
            'name' => 'New SACCO',
            'legal_name' => 'New SACCO Limited',
            'location' => 'Mbarara',
            'currency' => 'UGX',
            'admin_name' => 'Tenant Administrator',
            'admin_email' => 'tenant.admin@example.test',
            'admin_password' => 'tenant-secure-password',
            'admin_password_confirmation' => 'tenant-secure-password',
        ]);
        $response->assertRedirect(route('platform.tenants.index'));

        $tenant = Tenant::query()->where('code', 'NEW_SACCO')->firstOrFail();
        $this->assertDatabaseHas('users', [
            'tenant_id' => $tenant->id,
            'email' => 'tenant.admin@example.test',
            'role' => 'system_admin',
        ]);
        $this->assertDatabaseHas('chart_of_accounts', [
            'tenant_id' => $tenant->id,
            'code' => $tenant->cash_account_code,
        ]);
    }
}
