<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use App\Notifications\MemberLoginCodeNotification;
use App\Notifications\PrivilegedLoginCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SharedRoleCredentialsTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_logout_regenerate_the_session_id(): void
    {
        Notification::fake();
        $tenantAdmin = User::factory()->create([
            'role' => 'system_admin',
            'password' => Hash::make('administrator-password'),
            'is_active' => true,
        ]);
        $sessionIdBeforeLogin = $this->app['session.store']->getId();

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $tenantAdmin->email,
            'password' => 'administrator-password',
        ])->assertRedirect(route('privileged.login-code.show'));
        $code = Notification::sent($tenantAdmin, PrivilegedLoginCodeNotification::class)->first()->code;
        $this->post(route('privileged.login-code.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard'));

        $sessionIdAfterLogin = $this->app['session.store']->getId();
        $this->assertNotSame($sessionIdBeforeLogin, $sessionIdAfterLogin);
        $this->assertTrue($this->app['session.store']->has('password_hash_web'));

        $this->post(route('logout'))->assertRedirect(route('system-admin.login'));
        $this->assertNotSame($sessionIdAfterLogin, $this->app['session.store']->getId());
        $this->assertGuest();
        $this->assertFalse(Auth::check());
    }

    public function test_same_email_and_password_can_sign_in_through_each_role_specific_entry(): void
    {
        Notification::fake();
        $tenantAdmin = User::factory()->create([
            'role' => 'system_admin',
            'email' => 'asifiwe@gmail.com',
            'password' => Hash::make('12345'),
            'is_active' => true,
        ]);
        $tenantId = $tenantAdmin->tenant_id;
        $member = Member::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $tenantId,
            'member_no' => 'DEMO-SHARED-001',
            'full_name' => 'Demo Shared Member',
            'joined_at' => today()->toDateString(),
            'status' => 'active',
        ]);
        $memberUser = User::factory()->create([
            'tenant_id' => $tenantId,
            'member_id' => $member->id,
            'role' => 'member',
            'email' => 'asifiwe@gmail.com',
            'password' => Hash::make('719284'),
            'is_active' => true,
            'password_setup_required' => false,
            'email_verified_at' => now(),
        ]);
        User::factory()->create([
            'tenant_id' => $tenantId,
            'role' => 'cashier',
            'email' => 'asifiwe@gmail.com',
            'password' => Hash::make('12345'),
            'is_active' => true,
        ]);
        $platformAdmin = User::factory()->create([
            'tenant_id' => null,
            'role' => 'platform_admin',
            'email' => 'asifiwe@gmail.com',
            'password' => Hash::make('12345'),
            'is_active' => true,
        ]);

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => 'asifiwe@gmail.com',
            'password' => '12345',
        ])->assertRedirect(route('privileged.login-code.show'));
        $adminCode = Notification::sent($tenantAdmin, PrivilegedLoginCodeNotification::class)->first()->code;
        $this->post(route('privileged.login-code.verify'), ['code' => $adminCode])
            ->assertRedirect(route('dashboard'));
        $this->post(route('logout'))->assertRedirect(route('system-admin.login'));

        $this->post(route('member.login'), [
            'member_number' => $member->member_no,
            'pin' => '719284',
        ])->assertRedirect(route('member.login-code.show'));
        $loginCode = Notification::sent($memberUser, MemberLoginCodeNotification::class)->first();
        preg_match('/\b(\d{6})\b/', $loginCode->toMail($memberUser)->introLines[0], $matches);
        $this->post(route('member.login-code.verify'), ['code' => $matches[1]])
            ->assertRedirect(route('portal.home'));
        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->post(route('staff.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => 'asifiwe@gmail.com',
            'password' => '12345',
        ])->assertRedirect(route('dashboard'));
        $this->post(route('logout'))->assertRedirect(route('staff.login'));

        $this->post(route('platform.login.submit'), [
            'email' => 'asifiwe@gmail.com',
            'password' => '12345',
        ])->assertRedirect(route('privileged.login-code.show'));
        $platformCode = Notification::sent($platformAdmin, PrivilegedLoginCodeNotification::class)->first()->code;
        $this->post(route('privileged.login-code.verify'), ['code' => $platformCode])
            ->assertRedirect(route('platform.tenants.index'));
    }

    public function test_password_reset_response_does_not_reveal_duplicate_accounts(): void
    {
        $tenantId = User::factory()->create([
            'role' => 'system_admin',
            'email' => 'asifiwe@gmail.com',
            'is_active' => true,
        ])->tenant_id;
        User::factory()->create([
            'tenant_id' => $tenantId,
            'role' => 'cashier',
            'email' => 'asifiwe@gmail.com',
            'is_active' => true,
        ]);

        Notification::fake();
        $this->post(route('password.email'), [
            'email' => 'asifiwe@gmail.com',
        ])->assertSessionHas('status', 'If an account exists for that email address, password reset instructions will be sent.')
            ->assertSessionHasNoErrors();
        Notification::assertNothingSent();
    }

    public function test_password_reset_response_does_not_reveal_if_email_exists(): void
    {
        $user = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        Notification::fake();

        $this->post(route('password.email'), [
            'email' => $user->email,
        ])->assertSessionHas('status', 'If an account exists for that email address, password reset instructions will be sent.');

        $this->post(route('password.email'), [
            'email' => 'not-registered@example.test',
        ])->assertSessionHas('status', 'If an account exists for that email address, password reset instructions will be sent.');
    }
}
