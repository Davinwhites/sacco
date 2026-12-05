<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\User;
use App\Notifications\MemberAccessSetupNotification;
use App\Notifications\MemberLoginCodeNotification;
use App\Services\Accounting\JournalService;
use App\Services\Savings\SavingsService;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MemberPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_dashboard_shows_only_their_own_accounts_and_loan_applications(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        [$member, $user] = $this->createPortalMember('M-PORTAL');
        $otherMember = $this->createMember('M-OTHER');
        $account = $this->createAccount($member, 'S-PORTAL');
        $otherAccount = $this->createAccount($otherMember, 'S-OTHER');
        DB::table('share_accounts')->insert([
            'tenant_id' => $member->tenant_id,
            'member_id' => $member->id,
            'units' => 3,
            'balance' => '1500.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('share_accounts')->insert([
            'tenant_id' => $otherMember->tenant_id,
            'member_id' => $otherMember->id,
            'units' => 99,
            'balance' => '85000.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(SavingsService::class)->deposit((int) $account->id, '250.00', 'portal-test-own-deposit', '2026-10-20', (int) $user->id);
        app(SavingsService::class)->deposit((int) $otherAccount->id, '900.00', 'portal-test-other-deposit', '2026-10-20');
        $this->createLoanApplication($member, $user, 'Own loan application', '1200.00');
        $this->createLoanApplication($otherMember, $user, 'Other member loan application', '5000.00');

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('portal.home'));
        $this->get(route('portal.home'))
            ->assertOk()
            ->assertSee('S-PORTAL')
            ->assertDontSee('S-OTHER')
            ->assertSee('Total savings')
            ->assertSee('250.00 UGX')
            ->assertSee('1,500.00 UGX')
            ->assertSee('SHARES HELD')
            ->assertSee('250.00')
            ->assertDontSee('5000.00')
            ->assertDontSee('85,000.00')
            ->assertSee('Own loan application');
    }

    public function test_member_can_view_their_statement_but_cannot_view_another_members_statement(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        [$member, $user] = $this->createPortalMember('M-STATEMENT');
        $member->forceFill([
            'national_id_number' => 'CM987654321',
            'location' => 'Kampala',
        ])->save();
        $otherMember = $this->createMember('M-STATEMENT-OTHER');
        $account = $this->createAccount($member, 'S-STATEMENT');
        $otherAccount = $this->createAccount($otherMember, 'S-STATEMENT-OTHER');
        app(SavingsService::class)->deposit((int) $account->id, '310.25', 'portal-statement-own', '2026-10-20', (int) $user->id);
        app(SavingsService::class)->deposit((int) $otherAccount->id, '800.00', 'portal-statement-other', '2026-10-20');

        $this->actingAs($user)->get(route('portal.statement', $account))
            ->assertOk()
            ->assertSee('310.25')
            ->assertDontSee('800.00');
        $this->get(route('portal.statement', $otherAccount))->assertNotFound();

        $query = ['period' => 'custom', 'from' => '2026-10-20', 'to' => '2026-10-20'];
        $this->get(route('portal.statement.full', $query))
            ->assertOk()
            ->assertSee('CM987654321')
            ->assertSee('Kampala')
            ->assertSee('Savings closing balance')
            ->assertSee('310.25')
            ->assertDontSee('800.00');
        $download = $this->get(route('portal.statement.full.download', $query));
        $download->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $statementHtml = $download->streamedContent();
        $this->assertStringContainsString('Member account statement', $statementHtml);
        $this->assertStringContainsString('310.25', $statementHtml);
    }

    public function test_member_role_without_linked_member_record_is_denied(): void
    {
        $user = User::factory()->create(['role' => 'member', 'is_active' => true]);

        $this->actingAs($user)->get(route('portal.home'))->assertForbidden();
    }

    public function test_member_can_view_their_mobile_account_profile(): void
    {
        [$member, $user] = $this->createPortalMember('M-PORTAL-PROFILE');

        $this->actingAs($user)->get(route('portal.profile'))
            ->assertOk()
            ->assertSee($member->member_no)
            ->assertSee('PIN & security')
            ->assertSee('Help & support');
    }

    public function test_member_sees_loan_products_as_cards_with_their_configured_terms(): void
    {
        [$member, $user] = $this->createPortalMember('M-PORTAL-PRODUCTS');
        $applicationId = $this->createLoanApplication($member, $user, 'Emergency support loan', '60000.00');
        $productVersionId = DB::table('loan_applications')
            ->where('id', $applicationId)
            ->value('loan_product_version_id');
        DB::table('loan_product_versions')->where('id', $productVersionId)->update([
            'description' => 'Affordable financing for community projects.',
            'annual_penalty_rate_percent' => '20.0000',
            'compulsory_guarantors' => 2,
            'requires_crb' => true,
            'disburse_to_phone' => false,
        ]);

        $this->actingAs($user)->get(route('portal.loans'))
            ->assertOk()
            ->assertSee('Loan products')
            ->assertSee('Emergency support loan')
            ->assertSee('Affordable financing for community projects.')
            ->assertSee('Maximum loan amount')
            ->assertSee('60,000.00')
            ->assertSee('Annual interest rate')
            ->assertSee('Annual penalty rate')
            ->assertSee('20.00%')
            ->assertSee('Maximum loan period')
            ->assertSee('Interest method')
            ->assertSee('Compulsory guarantors')
            ->assertSee('Requires CRB')
            ->assertSee('Yes')
            ->assertSee('Disburse to phone')
            ->assertSee('No')
            ->assertSee('Manual')
            ->assertSee('Apply for this loan')
            ->assertSee('data-loan-product-id="'.$productVersionId.'"', false);
    }

    public function test_member_sees_their_repayment_schedule_with_exact_decimal_totals(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        [$member, $user] = $this->createPortalMember('M-PORTAL-SCHEDULE');
        $applicationId = $this->createLoanApplication($member, $user, 'Scheduled loan', '200.00');
        $journalId = app(JournalService::class)->post(
            'PORTAL-LOAN-DISBURSEMENT',
            '2026-10-20',
            'Portal schedule test',
            [
                ['account_code' => config('sacco.accounts.cash'), 'debit' => '200.00'],
                ['account_code' => config('sacco.accounts.member_savings'), 'credit' => '200.00'],
            ],
            (int) $user->id,
        );
        $loanId = DB::table('loans')->insertGetId([
            'tenant_id' => $member->tenant_id,
            'loan_no' => 'L-PORTAL-01',
            'loan_application_id' => $applicationId,
            'member_id' => $member->id,
            'principal' => '200.00',
            'principal_outstanding' => '170.00',
            'status' => 'active',
            'disbursement_journal_id' => $journalId,
            'disbursed_on' => '2026-10-20',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $dueDate = now()->addDays(30)->toDateString();
        DB::table('loan_schedules')->insert([
            'tenant_id' => $member->tenant_id,
            'loan_id' => $loanId,
            'instalment_no' => 1,
            'due_date' => $dueDate,
            'principal_due' => '80.00',
            'interest_due' => '10.00',
            'principal_paid' => '30.00',
            'interest_paid' => '5.00',
        ]);

        $this->actingAs($user)->get(route('portal.home'))
            ->assertOk()
            ->assertSee('L-PORTAL-01')
            ->assertSee(\Illuminate\Support\Carbon::parse($dueDate)->format('d M Y'))
            ->assertSee('90.00 UGX')
            ->assertSee('35.00 UGX')
            ->assertSee('55.00 UGX')
            ->assertSee('Upcoming');
    }

    public function test_registrar_can_provision_an_audited_portal_account_without_setting_a_password(): void
    {
        $notifications = Notification::fake();
        $registrar = User::factory()->create([
            'role' => 'registrar',
            'is_active' => true,
            'password' => Hash::make('registrar-current-password'),
        ]);
        $member = $this->createMember('M-PORTAL-CREATE');

        $this->app['config']->set('app.url', 'https://sacco.example.test');
        $this->withServerVariables([
            'HTTP_HOST' => 'attacker.example.test',
            'SERVER_NAME' => 'attacker.example.test',
        ])->actingAs($registrar)->post(route('members.portal-account.store', $member), [
            'email' => 'member@example.test',
            'current_password' => 'registrar-current-password',
        ])->assertRedirect(route('members.show', $member));

        $portalUser = User::where('email', 'member@example.test')->firstOrFail();
        $this->assertSame('member', $portalUser->role);
        $this->assertSame($member->id, $portalUser->member_id);
        $this->assertTrue($portalUser->password_setup_required);
        $this->assertFalse(Hash::check('sacco@12', $portalUser->password));
        $notifications->assertSentTo($portalUser, MemberAccessSetupNotification::class);
        $setupUrl = $notifications->sent($portalUser, MemberAccessSetupNotification::class)
            ->first()->toMail($portalUser)->actionUrl;
        $this->assertStringStartsWith('https://sacco.example.test/member/setup/', $setupUrl);
        $this->assertStringNotContainsString('attacker.example.test', $setupUrl);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $registrar->id,
            'action' => 'member.portal_account.created',
            'reference' => $member->member_no,
        ]);
    }

    public function test_registrar_cannot_provision_portal_access_for_inactive_member(): void
    {
        $registrar = User::factory()->create([
            'role' => 'registrar',
            'is_active' => true,
            'password' => Hash::make('registrar-current-password'),
        ]);
        $member = $this->createMember('M-INACTIVE-PORTAL', 'suspended');

        $this->actingAs($registrar)->post(route('members.portal-account.store', $member), [
            'email' => 'inactive.member@example.test',
            'current_password' => 'registrar-current-password',
        ])->assertSessionHasErrors('member');

        $this->assertDatabaseMissing('users', ['email' => 'inactive.member@example.test']);
    }

    public function test_registered_member_sets_pin_once_using_email_setup_link_then_can_sign_in(): void
    {
        $notifications = Notification::fake();
        $registrar = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('registrar-current-password'),
        ]);

        $this->actingAs($registrar)->post(route('members.store'), [
            'member_no' => 'M-FIRST-ACCESS',
            'full_name' => 'First Access Member',
            'email' => 'first.access@example.test',
            'phone' => '0700001000',
        ])->assertRedirect();

        $portalUser = User::query()->where('email', 'first.access@example.test')->firstOrFail();
        $member = Member::query()->findOrFail($portalUser->member_id);
        $this->assertSame($member->id, $portalUser->member_id);
        $this->assertTrue($portalUser->password_setup_required);
        $this->assertFalse(Hash::check('sacco@12', $portalUser->password));
        $notifications->assertSentTo($portalUser, MemberAccessSetupNotification::class);

        $notification = $notifications->sent($portalUser, MemberAccessSetupNotification::class)->first();
        $setupUrl = $notification->toMail($portalUser)->actionUrl;
        $token = basename((string) parse_url($setupUrl, PHP_URL_PATH));

        $this->post(route('logout'));
        $this->post(route('member.login'), [
            'member_number' => $member->member_no,
            'pin' => 'sacco@12',
        ])->assertSessionHasErrors('pin');

        $this->get(route('member.setup.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Create your PIN')
            ->assertSee($portalUser->email);
        $this->post(route('member.setup.store', ['token' => $token]), [
            'pin' => '739184',
            'pin_confirmation' => '739184',
        ])->assertRedirect(route('home'));

        $this->assertFalse($portalUser->fresh()->password_setup_required);
        $this->assertTrue(Hash::check('739184', $portalUser->fresh()->password));
        $this->post(route('member.setup.store', ['token' => $token]), [
            'pin' => '839172',
            'pin_confirmation' => '839172',
        ])->assertSessionHasErrors('token');

        $this->post(route('member.login'), [
            'member_number' => $member->member_no,
            'pin' => '739184',
        ])->assertRedirect(route('member.login-code.show'));
        $loginCode = $notifications->sent($portalUser, MemberLoginCodeNotification::class)->first();
        preg_match('/\b(\d{6})\b/', $loginCode->toMail($portalUser)->introLines[0], $matches);
        $this->post(route('member.login-code.verify'), ['code' => $matches[1]])
            ->assertRedirect(route('portal.home'));
    }

    public function test_staff_can_deactivate_member_portal_access_and_the_session_is_revoked(): void
    {
        $registrar = User::factory()->create([
            'role' => 'registrar',
            'is_active' => true,
            'password' => Hash::make('registrar-current-password'),
        ]);
        [$member, $portalUser] = $this->createPortalMember('M-PORTAL-DEACTIVATE');

        $this->actingAs($registrar)->patch(route('members.portal-account.update', $member), [
            'is_active' => '0',
            'current_password' => 'registrar-current-password',
        ])->assertRedirect(route('members.show', $member));

        $this->assertFalse($portalUser->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $registrar->id,
            'action' => 'member.portal_account.updated',
            'reference' => $member->member_no,
        ]);
        $this->actingAs($portalUser->fresh())->get(route('portal.home'))->assertRedirect(route('login'));
    }

    /**
     * @return array{Member, User}
     */
    private function createPortalMember(string $memberNo): array
    {
        $member = $this->createMember($memberNo);
        $user = User::factory()->create([
            'name' => $member->full_name,
            'email' => strtolower($memberNo).'@example.test',
            'role' => 'member',
            'is_active' => true,
            'member_id' => $member->id,
        ]);

        return [$member, $user];
    }

    private function createMember(string $memberNo, string $status = 'active'): Member
    {
        return Member::create([
            'member_no' => $memberNo,
            'full_name' => "Member {$memberNo}",
            'status' => $status,
            'joined_at' => '2026-10-20',
        ]);
    }

    private function createAccount(Member $member, string $accountNo): SavingsAccount
    {
        return SavingsAccount::create([
            'member_id' => $member->id,
            'account_no' => $accountNo,
        ]);
    }

    private function createLoanApplication(Member $member, User $user, string $productName, string $amount): int
    {
        $productId = DB::table('loan_products')->insertGetId([
            'tenant_id' => $member->tenant_id,
            'name' => $productName,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $versionId = DB::table('loan_product_versions')->insertGetId([
            'tenant_id' => $member->tenant_id,
            'loan_product_id' => $productId,
            'version' => 1,
            'min_amount' => $amount,
            'max_amount' => $amount,
            'annual_rate_percent' => '0.0000',
            'interest_method' => 'flat',
            'frequency' => 'monthly',
            'max_instalments' => 12,
            'allocation_order' => json_encode(['interest', 'principal']),
            'rounding_scale' => 2,
            'effective_from' => '2026-10-20',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('loan_applications')->insertGetId([
            'tenant_id' => $member->tenant_id,
            'member_id' => $member->id,
            'loan_product_version_id' => $versionId,
            'amount' => $amount,
            'instalments' => 12,
            'status' => 'pending_approval',
            'prepared_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
