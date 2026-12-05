<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_can_open_staff_management_from_dashboard(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->actingAs($administrator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('staff.index'));

        $this->get(route('staff.index'))
            ->assertOk()
            ->assertSee('Create staff account')
            ->assertSee('Your current administrator password')
            ->assertSee('not the new staff member')
            ->assertSee('Staff accounts');
    }

    public function test_non_admin_cannot_access_staff_management(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);

        $this->actingAs($cashier)
            ->get(route('staff.index'))
            ->assertForbidden();
    }

    public function test_admin_can_create_staff_and_audit_without_recording_password(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->actingAs($administrator)->post(route('staff.store'), [
            'name' => 'New Cashier',
            'email' => 'new.cashier@example.test',
            'role' => 'cashier',
            'password' => 'a-secure-initial-password',
            'password_confirmation' => 'a-secure-initial-password',
            'current_password' => 'administrator-password',
        ])->assertRedirect(route('staff.index'));

        $this->assertDatabaseHas('users', [
            'name' => 'New Cashier',
            'email' => 'new.cashier@example.test',
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $audit = DB::table('audit_logs')->where('action', 'user.created')->first();
        $this->assertSame($administrator->id, $audit->user_id);
        $this->assertSame('new.cashier@example.test', $audit->reference);
        $this->assertStringNotContainsString('a-secure-initial-password', $audit->after);
    }

    public function test_admin_can_create_staff_with_an_email_already_used_by_a_different_role(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'email' => 'asifiwe@gmail.com',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->actingAs($administrator)->post(route('staff.store'), [
            'name' => 'Demo Cashier',
            'email' => 'asifiwe@gmail.com',
            'role' => 'cashier',
            'password' => 'a-secure-initial-password',
            'password_confirmation' => 'a-secure-initial-password',
            'current_password' => 'administrator-password',
        ])->assertRedirect(route('staff.index'));

        $this->assertDatabaseHas('users', [
            'tenant_id' => $administrator->tenant_id,
            'email' => 'asifiwe@gmail.com',
            'role' => 'cashier',
            'name' => 'Demo Cashier',
        ]);
    }

    public function test_staff_account_creation_rejects_a_new_staff_password_as_admin_confirmation(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->actingAs($administrator)->post(route('staff.store'), [
            'name' => 'Another Cashier',
            'email' => 'another.cashier@example.test',
            'role' => 'cashier',
            'password' => 'a-secure-initial-password',
            'password_confirmation' => 'a-secure-initial-password',
            'current_password' => 'a-secure-initial-password',
        ])->assertSessionHasErrors('current_password');

        $this->assertDatabaseMissing('users', ['email' => 'another.cashier@example.test']);
    }

    public function test_admin_can_change_staff_role_and_deactivate_with_audit(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);
        $staff = User::factory()->create(['role' => 'cashier', 'is_active' => true]);

        $this->actingAs($administrator)->patch(route('staff.update', $staff), [
            'role' => 'registrar',
            'is_active' => '0',
            'current_password' => 'administrator-password',
        ])->assertRedirect(route('staff.index'));

        $this->assertSame('registrar', $staff->fresh()->role);
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $administrator->id,
            'action' => 'user.updated',
            'reference' => $staff->email,
        ]);

        $this->flushSession();
        $this->actingAs($staff->fresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('staff.login'));
    }

    public function test_admin_cannot_change_own_role_or_access(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->actingAs($administrator)->patch(route('staff.update', $administrator), [
            'role' => 'cashier',
            'is_active' => '0',
            'current_password' => 'administrator-password',
        ])->assertForbidden();

        $this->assertSame('system_admin', $administrator->fresh()->role);
        $this->assertTrue($administrator->fresh()->is_active);
    }

    public function test_admin_cannot_assign_system_admin_role_through_staff_form(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->actingAs($administrator)->post(route('staff.store'), [
            'name' => 'Second Administrator',
            'email' => 'second.admin@example.test',
            'role' => 'system_admin',
            'password' => 'a-secure-initial-password',
            'password_confirmation' => 'a-secure-initial-password',
            'current_password' => 'administrator-password',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'second.admin@example.test']);
    }

    public function test_admin_cannot_change_a_system_admin_through_staff_form(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);
        $anotherAdministrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);

        $this->actingAs($administrator)->patch(route('staff.update', $anotherAdministrator), [
            'role' => 'cashier',
            'is_active' => '0',
            'current_password' => 'administrator-password',
        ])->assertForbidden();

        $this->assertSame('system_admin', $anotherAdministrator->fresh()->role);
        $this->assertTrue($anotherAdministrator->fresh()->is_active);
    }
}
