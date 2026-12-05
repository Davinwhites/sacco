<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PrivilegedLoginCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PrivilegedLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountants_and_credit_approvers_must_verify_an_email_code(): void
    {
        Notification::fake();

        foreach (['accountant', 'credit_approver'] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_active' => true,
                'password' => Hash::make('privileged-password'),
            ]);

            $this->post(route('staff.login.submit'), [
                'tenant_code' => 'ASIFIWE',
                'email' => $user->email,
                'password' => 'privileged-password',
            ])->assertRedirect(route('privileged.login-code.show'));
            $this->assertGuest();

            $code = Notification::sent($user, PrivilegedLoginCodeNotification::class)->last()->code;
            $this->post(route('privileged.login-code.verify'), ['code' => $code])
                ->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($user);

            $this->post(route('logout'))->assertRedirect(route('staff.login'));
            $this->flushSession();
        }
    }

    public function test_five_incorrect_codes_consume_the_challenge(): void
    {
        Notification::fake();
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $administrator->email,
            'password' => 'administrator-password',
        ])->assertRedirect(route('privileged.login-code.show'));
        $code = Notification::sent($administrator, PrivilegedLoginCodeNotification::class)->first()->code;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('privileged.login-code.verify'), ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        $this->assertDatabaseHas('privileged_login_challenges', [
            'user_id' => $administrator->id,
            'attempts' => 5,
        ]);
        $this->assertNotNull(DB::table('privileged_login_challenges')
            ->where('user_id', $administrator->id)->value('used_at'));
        $this->post(route('privileged.login-code.verify'), ['code' => $code])
            ->assertStatus(429);
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post(route('privileged.login-code.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travelBack();
    }

    public function test_expired_code_cannot_authenticate_a_privileged_user(): void
    {
        Notification::fake();
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $administrator->email,
            'password' => 'administrator-password',
        ])->assertRedirect(route('privileged.login-code.show'));
        $code = Notification::sent($administrator, PrivilegedLoginCodeNotification::class)->first()->code;
        DB::table('privileged_login_challenges')
            ->where('user_id', $administrator->id)
            ->update(['expires_at' => now()->subMinute()]);

        $this->post(route('privileged.login-code.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_resend_invalidates_the_old_code_and_enforces_a_send_limit(): void
    {
        Notification::fake();
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $administrator->email,
            'password' => 'administrator-password',
        ])->assertRedirect(route('privileged.login-code.show'));
        $originalCode = Notification::sent($administrator, PrivilegedLoginCodeNotification::class)->first()->code;

        $this->post(route('privileged.login-code.resend'))->assertRedirect(route('privileged.login-code.show'));
        $this->post(route('privileged.login-code.resend'))->assertRedirect(route('privileged.login-code.show'));
        $this->post(route('privileged.login-code.resend'))->assertSessionHasErrors('code');
        $codes = Notification::sent($administrator, PrivilegedLoginCodeNotification::class);
        $this->assertCount(3, $codes);
        $latestCode = $codes->last()->code;

        $this->post(route('privileged.login-code.verify'), ['code' => $originalCode])
            ->assertSessionHasErrors('code');
        $this->post(route('privileged.login-code.verify'), ['code' => $latestCode])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($administrator);
    }
}
