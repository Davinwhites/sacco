<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Notifications\PrivilegedLoginCodeNotification;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_sign_in_and_view_their_authorized_sections(): void
    {
        $user = User::factory()->create([
            'role' => 'registrar',
            'is_active' => true,
            'password' => Hash::make('correct horse battery staple'),
        ]);

        $this->post(route('staff.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $user->email,
            'password' => 'correct horse battery staple',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('members.index'))->assertOk();
        $this->get(route('members.create'))->assertOk();
        $member = Member::create([
            'member_no' => 'M-ACCESS',
            'full_name' => 'Access Test',
            'joined_at' => '2026-10-20',
        ]);
        $account = SavingsAccount::create([
            'member_id' => $member->id,
            'account_no' => 'S-ACCESS',
        ]);
        $this->post(route('savings.deposit', $account))->assertForbidden();
        $this->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Access Test')
            ->assertDontSee('0.00');
        $this->get(route('savings.show', $account))->assertForbidden();
    }

    public function test_inactive_staff_cannot_sign_in(): void
    {
        $user = User::factory()->create([
            'role' => 'registrar',
            'is_active' => false,
            'password' => Hash::make('correct horse battery staple'),
        ]);

        $this->post(route('staff.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $user->email,
            'password' => 'correct horse battery staple',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_system_admin_and_staff_have_separate_sign_in_routes(): void
    {
        Notification::fake();
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);
        $staff = User::factory()->create([
            'role' => 'cashier',
            'is_active' => true,
            'password' => Hash::make('staff-member-password'),
        ]);

        $this->get(route('system-admin.login'))
            ->assertOk()
            ->assertSee('System administrator sign in');
        $this->get(route('staff.login'))
            ->assertOk()
            ->assertSee('STAFF PORTAL');

        $this->from(route('staff.login'))->post(route('staff.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $administrator->email,
            'password' => 'administrator-password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->from(route('system-admin.login'))->post(route('system-admin.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $staff->email,
            'password' => 'staff-member-password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('system-admin.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $administrator->email,
            'password' => 'administrator-password',
        ])->assertRedirect(route('privileged.login-code.show'));
        $this->assertGuest();
        $code = Notification::sent($administrator, PrivilegedLoginCodeNotification::class)->first()->code;
        $this->post(route('privileged.login-code.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($administrator);
    }

    public function test_deactivated_staff_are_logged_out_on_the_next_request(): void
    {
        $user = User::factory()->create(['role' => 'registrar', 'is_active' => true]);
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->get(route('dashboard'))->assertRedirect(route('staff.login'));
        $this->assertGuest();
    }

    public function test_users_without_member_creation_permission_are_denied(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);

        $this->actingAs($cashier)
            ->get(route('members.create'))
            ->assertForbidden();
    }

    public function test_member_creation_is_validated_and_audited(): void
    {
        $registrar = User::factory()->create(['role' => 'registrar', 'is_active' => true]);

        $this->actingAs($registrar)->post(route('members.store'), [
            'member_no' => 'M-1001',
            'full_name' => 'Sample Member',
            'email' => 'sample.member@example.test',
            'phone' => '+256700000000',
        ])->assertRedirect();

        $member = Member::query()->where('full_name', 'Sample Member')->firstOrFail();
        $this->assertMatchesRegularExpression('/^M-[0-9A-HJKMNP-TV-Z]{26}$/', $member->member_no);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member.created',
            'user_id' => $registrar->id,
            'reference' => $member->member_no,
        ]);

        $this->actingAs($registrar)->post(route('members.store'), [
            'full_name' => 'Second Sample Member',
            'email' => 'second.sample.member@example.test',
            'phone' => '+256700000001',
        ])->assertRedirect();

        $secondMember = Member::query()->where('full_name', 'Second Sample Member')->firstOrFail();
        $this->assertNotSame($member->member_no, $secondMember->member_no);
    }

    public function test_member_names_are_escaped_when_rendered(): void
    {
        $registrar = User::factory()->create(['role' => 'registrar', 'is_active' => true]);
        $member = Member::create([
            'member_no' => 'M-ESCAPE',
            'full_name' => '<script>alert(1)</script>',
            'joined_at' => '2026-10-20',
        ]);

        $this->actingAs($registrar)
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_cashier_can_post_a_deposit_with_a_balanced_journal_and_audit_record(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);
        $member = Member::create([
            'member_no' => 'M-DEPOSIT',
            'full_name' => 'Deposit Test',
            'joined_at' => '2026-10-20',
        ]);
        $account = SavingsAccount::create([
            'member_id' => $member->id,
            'account_no' => 'S-DEPOSIT',
        ]);

        $this->actingAs($cashier)->post(route('savings.deposit', $account), [
            'amount' => '1200.50',
            'business_date' => '2026-10-20',
            'idempotency_key' => 'test-deposit-unique-key',
        ])->assertRedirect(route('savings.show', $account));

        $this->assertSame('1200.50', $account->fresh()->balance);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'savings.transaction.deposit.posted',
            'user_id' => $cashier->id,
        ]);
        $this->assertSame(
            (string) DB::table('journal_lines')->sum('debit'),
            (string) DB::table('journal_lines')->sum('credit'),
        );
    }

    public function test_there_is_no_public_registration_route(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_system_admin_can_create_audited_staff_user_from_cli(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);

        $this->artisan('sacco:user:create', [
            'name' => 'Sample Cashier',
            'email' => 'cashier@example.test',
            'role' => 'cashier',
        ])
            ->expectsQuestion('Administrator email', $administrator->email)
            ->expectsQuestion('Administrator password', 'administrator-password')
            ->expectsQuestion('New staff password (minimum 12 characters)', 'new-cashier-password')
            ->expectsQuestion('Confirm new staff password', 'new-cashier-password')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'cashier@example.test',
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $administrator->id,
            'action' => 'user.created',
            'reference' => 'cashier@example.test',
        ]);
    }
}
