<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_user_can_change_password_after_confirming_current_password(): void
    {
        $this->app['config']->set('session.driver', 'database');
        $user = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
            'remember_token' => 'old-remember-token',
        ]);
        $otherUser = User::factory()->create(['role' => 'cashier', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('account.security.edit'))
            ->assertOk()
            ->assertSee('Update your password');
        $stalePasswordHash = Auth::guard()->hashPasswordForCookie($user->password);
        DB::table('sessions')->insert($this->sessionRecord('other-device-session', $user->id));
        DB::table('sessions')->insert($this->sessionRecord('unrelated-user-session', $otherUser->id));
        $this->post(route('account.security.update'), [
            'current_password' => 'administrator-password',
            'password' => 'new-administrator-password',
            'password_confirmation' => 'new-administrator-password',
        ])->assertRedirect(route('account.security.edit'))
            ->assertSessionHasNoErrors();

        $this->get(route('account.security.edit'))->assertOk();
        $user->refresh();
        $this->assertTrue(Hash::check('new-administrator-password', $user->password));
        $this->assertFalse(Hash::check('administrator-password', $user->password));
        $this->assertNotSame('old-remember-token', $user->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session']);
        $this->assertDatabaseHas('sessions', ['id' => 'unrelated-user-session', 'user_id' => $otherUser->id]);
        $this->flushSession();
        $this->actingAs($user->fresh())
            ->withSession(['password_hash_web' => $stalePasswordHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'user.password.changed',
        ]);
        $this->assertStringNotContainsString('new-administrator-password', (string) DB::table('audit_logs')
            ->where('action', 'user.password.changed')
            ->value('after'));
    }

    public function test_password_reset_revokes_existing_database_sessions(): void
    {
        $this->app['config']->set('session.driver', 'database');
        $user = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('old-administrator-password'),
        ]);
        $stalePasswordHash = Auth::guard()->hashPasswordForCookie($user->password);
        $token = Password::broker()->createToken($user);
        DB::table('sessions')->insert([
            $this->sessionRecord('reset-device-session-one', $user->id),
            $this->sessionRecord('reset-device-session-two', $user->id),
        ]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-administrator-password',
            'password_confirmation' => 'new-administrator-password',
        ])->assertRedirect(route('home'))
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('new-administrator-password', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'reset-device-session-one']);
        $this->assertDatabaseMissing('sessions', ['id' => 'reset-device-session-two']);
        $this->flushSession();
        $this->actingAs($user->fresh())
            ->withSession(['password_hash_web' => $stalePasswordHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'another-new-password',
            'password_confirmation' => 'another-new-password',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('new-administrator-password', $user->fresh()->password));
    }

    public function test_expired_password_reset_token_is_rejected(): void
    {
        $user = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('old-administrator-password'),
        ]);
        $token = Password::broker()->createToken($user);
        DB::table('password_reset_tokens')->where('email', $user->email)->update([
            'created_at' => now()->subMinutes(config('auth.passwords.users.expire') + 1),
        ]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-administrator-password',
            'password_confirmation' => 'new-administrator-password',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('old-administrator-password', $user->fresh()->password));
    }

    public function test_password_reset_notification_uses_configured_canonical_host(): void
    {
        $notifications = Notification::fake();
        $this->app['config']->set('app.url', 'https://sacco.example.test');
        $user = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);

        $this->withServerVariables([
            'HTTP_HOST' => 'attacker.example.test',
            'SERVER_NAME' => 'attacker.example.test',
        ])->post(route('password.email'), [
            'email' => $user->email,
        ])->assertSessionHas('status');

        $notification = $notifications->sent($user, ResetPassword::class)->first();
        $this->assertNotNull($notification);
        $actionUrl = $notification->toMail($user)->actionUrl;
        $this->assertStringStartsWith('https://sacco.example.test/reset-password/', $actionUrl);
        $this->assertStringNotContainsString('attacker.example.test', $actionUrl);
    }

    public function test_password_change_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create([
            'role' => 'registrar',
            'is_active' => true,
            'password' => Hash::make('current-password-value'),
        ]);

        $this->actingAs($user)->post(route('account.security.update'), [
            'current_password' => 'wrong-current-password',
            'password' => 'new-password-value',
            'password_confirmation' => 'new-password-value',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('current-password-value', $user->fresh()->password));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.password.changed']);
    }

    public function test_old_session_hash_is_rejected_with_non_database_session_driver(): void
    {
        $this->app['config']->set('session.driver', 'array');
        $user = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('old-administrator-password'),
        ]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $stalePasswordHash = Auth::guard()->hashPasswordForCookie($user->password);
        $this->post(route('account.security.update'), [
            'current_password' => 'old-administrator-password',
            'password' => 'new-administrator-password',
            'password_confirmation' => 'new-administrator-password',
        ])->assertRedirect(route('account.security.edit'));

        $this->flushSession();
        $this->actingAs($user->fresh())
            ->withSession(['password_hash_web' => $stalePasswordHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    private function sessionRecord(string $id, int $userId): array
    {
        return [
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Feature test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ];
    }
}
