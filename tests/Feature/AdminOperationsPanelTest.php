<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MemberAccessSetupNotification;
use App\Services\Savings\SavingsService;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminOperationsPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_admin_can_register_members_review_audit_and_view_financial_reports(): void
    {
        $notifications = Notification::fake();
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('class="admin-menu-toggle"', false)
            ->assertSee('aria-controls="admin-navigation"', false)
            ->assertSee('Clients')
            ->assertSee('Add Client')
            ->assertSee(route('members.create'))
            ->assertSee(route('reports.index'))
            ->assertSee(route('audit.index'))
            ->assertSee(route('loan-applications.index'))
            ->assertSee(route('loan-products.index'));

        $this->get(route('members.create'))
            ->assertOk()
            ->assertSee('Register a client')
            ->assertSee('generated automatically')
            ->assertSee('Full name')
            ->assertSee('Email address')
            ->assertSee('Phone number')
            ->assertDontSee('Initial password');
        $this->get(route('members.index'))
            ->assertOk()
            ->assertSee('Clients')
            ->assertSee('Add client');
        $this->post(route('members.store'), [
            'member_no' => 'ADMIN-001',
            'full_name' => 'Admin Registered Member',
            'email' => 'admin.member@example.test',
            'phone' => '0700000000',
        ])->assertRedirect();

        $member = Member::query()->where('full_name', 'Admin Registered Member')->firstOrFail();
        $memberUser = User::query()->where('email', 'admin.member@example.test')->firstOrFail();
        $this->assertSame($member->id, $memberUser->member_id);
        $this->assertTrue($memberUser->password_setup_required);
        $notifications->assertSentTo($memberUser, MemberAccessSetupNotification::class);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $admin->tenant_id,
            'action' => 'member.created',
            'subject_id' => $member->id,
        ]);
        $this->get(route('audit.index'))->assertOk()->assertSee('member.created');

        Member::query()->forceCreate([
            'tenant_id' => $admin->tenant_id,
            'member_no' => 'ADMIN-002',
            'full_name' => '=HYPERLINK("https://example.invalid")',
            'joined_at' => '2026-10-20',
            'status' => 'active',
        ]);
        $memberCsv = $this->get(route('reports.export', ['dataset' => 'members']));
        $this->assertStringContainsString("'=HYPERLINK", $memberCsv->streamedContent());
    }

    public function test_dashboard_hides_recent_activity_while_audit_trail_remains_available(): void
    {
        $admin = User::factory()->create([
            'name' => 'Dashboard Activity Admin',
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $otherTenant = Tenant::query()->create([
            'code' => 'ACTIVITY-OTHER',
            'name' => 'Other Activity SACCO',
            'currency' => 'UGX',
        ]);
        $otherAdmin = User::factory()->create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Other Tenant Admin',
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        DB::table('audit_logs')->insert([
            [
                'tenant_id' => $admin->tenant_id,
                'user_id' => $admin->id,
                'action' => 'savings.transaction.deposit.posted',
                'reference' => 'PRIVATE-MEMBER-REFERENCE',
                'created_at' => now(),
            ],
            [
                'tenant_id' => $otherTenant->id,
                'user_id' => $otherAdmin->id,
                'action' => 'other.tenant.secret.action',
                'reference' => 'OTHER-TENANT-REFERENCE',
                'created_at' => now(),
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Recent system activity')
            ->assertDontSee('Savings Transaction Deposit Posted')
            ->assertDontSee('PRIVATE-MEMBER-REFERENCE')
            ->assertDontSee('OTHER-TENANT-REFERENCE')
            ->assertDontSee('Other Tenant Admin')
            ->assertDontSee('Other Tenant Secret Action');

        $this->get(route('audit.index'))
            ->assertOk()
            ->assertSee('savings.transaction.deposit.posted')
            ->assertSee('Dashboard Activity Admin')
            ->assertDontSee('OTHER-TENANT-REFERENCE')
            ->assertDontSee('Other Tenant Secret Action');

        $cashier = User::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $this->actingAs($cashier)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Recent system activity')
            ->assertDontSee('Savings Transaction Deposit Posted');
    }

    public function test_tenant_admin_can_view_savings_accounts_with_their_member_relationship(): void
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        for ($number = 1; $number <= 20; $number++) {
            $member = Member::query()->create([
                'member_no' => sprintf('SAVINGS-REL-%03d', $number),
                'full_name' => $number === 1 ? 'Savings Relationship Member' : "Savings Member {$number}",
                'joined_at' => '2026-10-20',
                'status' => 'active',
            ]);
            SavingsAccount::query()->create([
                'member_id' => $member->id,
                'account_no' => sprintf('SAVINGS-REL-ACCOUNT-%03d', $number),
                'status' => 'active',
            ]);
        }

        $memberQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$memberQueries): void {
            if (str_contains($query->sql, 'from "members"')) {
                $memberQueries++;
            }
        });

        $this->actingAs($admin)
            ->get(route('savings.index'))
            ->assertOk()
            ->assertSee('Savings Relationship Member')
            ->assertSee('SAVINGS-REL-001')
            ->assertSee('SAVINGS-REL-020');
        $this->assertSame(1, $memberQueries, 'Savings index should load all member details with one relationship query.');

        $account = SavingsAccount::query()->where('account_no', 'SAVINGS-REL-ACCOUNT-001')->firstOrFail();
        $this->get(route('savings.show', $account))
            ->assertOk()
            ->assertSee('Savings Relationship Member');
    }

    public function test_tenant_admin_can_post_an_audited_savings_deposit(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $member = Member::query()->create([
            'member_no' => 'ADMIN-DEPOSIT-001',
            'full_name' => 'Admin Deposit Member',
            'joined_at' => today()->toDateString(),
            'status' => 'active',
        ]);
        $account = SavingsAccount::query()->create([
            'member_id' => $member->id,
            'account_no' => 'ADMIN-DEPOSIT-SAVINGS',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('savings.show', $account))
            ->assertOk()
            ->assertSee('Record a deposit');
        $this->post(route('savings.deposit', $account), [
            'amount' => '750.25',
            'business_date' => today()->toDateString(),
            'idempotency_key' => 'admin-deposit-test-001',
        ])->assertRedirect(route('savings.show', $account));

        $this->assertSame('750.25', $account->fresh()->balance);
        $this->assertDatabaseHas('savings_transactions', [
            'savings_account_id' => $account->id,
            'type' => 'deposit',
            'amount' => '750.25',
            'created_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'savings.transaction.deposit.posted',
        ]);
        $this->assertSame(1, SavingsTransaction::query()->where('savings_account_id', $account->id)->count());
    }

    public function test_admin_deposits_page_lists_tenant_member_deposits_and_account_actions(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $member = Member::query()->create([
            'member_no' => 'DEPOSIT-PAGE-001',
            'full_name' => 'Deposit Page Member',
            'joined_at' => today()->toDateString(),
        ]);
        $account = SavingsAccount::query()->create([
            'member_id' => $member->id,
            'account_no' => 'DEPOSIT-PAGE-ACCOUNT',
        ]);
        app(SavingsService::class)->deposit(
            (int) $account->id,
            '250.00',
            'deposit-page-test-key',
            today()->toDateString(),
            (int) $admin->id,
        );

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('deposits.index'));
        $this->get(route('deposits.index'))
            ->assertOk()
            ->assertSee('Deposit register')
            ->assertSee('Deposit Page Member')
            ->assertSee('DEPOSIT-PAGE-001')
            ->assertSee('250.00 UGX')
            ->assertSee('Record deposit')
            ->assertSee(route('savings.show', $account));

        $registrar = User::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'role' => 'registrar',
            'is_active' => true,
        ]);
        $this->actingAs($registrar)->get(route('deposits.index'))->assertForbidden();
    }

    public function test_member_identity_is_encrypted_and_photo_is_private(): void
    {
        Notification::fake();
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);

        $this->actingAs($admin)->post(route('members.store'), [
            'member_no' => 'PRIVATE-PROFILE-001',
            'full_name' => 'Private Profile Member',
            'email' => 'private.profile@example.test',
            'phone' => '0700001111',
            'national_id_number' => 'CM123456789',
            'occupation' => 'Farmer',
            'location' => 'Kampala',
            'next_of_kin_name' => 'Next Person',
            'next_of_kin_phone' => '0700002222',
            'next_of_kin_relationship' => 'Sibling',
            'photo' => UploadedFile::fake()->create('member.jpg', 50, 'image/jpeg'),
        ])->assertRedirect();

        $member = Member::query()->where('full_name', 'Private Profile Member')->firstOrFail();
        $storedNin = DB::table('members')->where('id', $member->id)->value('national_id_number');
        $this->assertNotSame('CM123456789', $storedNin);
        $this->assertSame('CM123456789', $member->fresh()->national_id_number);
        $this->assertSame('Farmer', $member->occupation);
        Storage::disk('local')->assertExists($member->photo_path);

        $this->get(route('members.photo', $member))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('members.show', $member))->assertOk()->assertSee('CM123456789');

        $memberUser = User::query()->where('email', 'private.profile@example.test')->firstOrFail();
        $otherMember = Member::query()->create([
            'member_no' => 'PRIVATE-PROFILE-002',
            'full_name' => 'Other Profile Member',
            'joined_at' => today()->toDateString(),
        ]);
        $this->flushSession();
        $this->actingAs($memberUser)->get(route('members.photo', $otherMember))->assertForbidden();

        $cashier = User::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $this->flushSession();
        $this->actingAs($cashier)
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Restricted to authorized roles')
            ->assertDontSee('CM123456789');
        $this->get(route('members.photo', $member))->assertForbidden();
    }

    public function test_admin_can_record_and_view_posted_operating_expenses(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $expenseAccountId = DB::table('chart_of_accounts')
            ->where('tenant_id', $admin->tenant_id)
            ->where('code', '5010')
            ->value('id');

        $this->actingAs($admin)->post(route('expenses.store'), [
            'expense_account_id' => $expenseAccountId,
            'reason' => 'Office stationery',
            'amount' => '125.50',
            'business_date' => today()->toDateString(),
        ])->assertRedirect(route('expenses.index'));

        $this->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('Office stationery')
            ->assertSee('General operating expenses')
            ->assertSee($admin->name);
        $this->assertDatabaseHas('operating_expenses', [
            'tenant_id' => $admin->tenant_id,
            'reason' => 'Office stationery',
            'amount' => '125.50',
        ]);
    }

    public function test_report_totals_and_csv_exports_are_tenant_scoped_and_accounting_decimal_safe(): void
    {
        $tenantA = Tenant::query()->where('code', 'ASIFIWE')->firstOrFail();
        $tenantB = Tenant::query()->create([
            'code' => 'OTHER',
            'name' => 'Other SACCO',
            'currency' => 'UGX',
        ]);
        $admin = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $otherAdmin = User::factory()->create([
            'tenant_id' => $tenantB->id,
            'role' => 'system_admin',
            'is_active' => true,
        ]);

        $incomeAccount = $this->createAccount($tenantA, '4100', 'Interest income', 'income');
        $expenseAccount = $this->createAccount($tenantA, '5100', 'Operating expense', 'expense');
        $cashAccount = DB::table('chart_of_accounts')
            ->where('tenant_id', $tenantA->id)
            ->where('code', $tenantA->cash_account_code)
            ->first();
        $cashAccountId = $cashAccount?->id ?? $this->createAccount(
            $tenantA,
            $tenantA->cash_account_code,
            'Cash',
            'asset',
        );
        $journalId = DB::table('journal_entries')->insertGetId([
            'tenant_id' => $tenantA->id,
            'reference' => 'REPORT-001',
            'business_date' => '2026-10-20',
            'description' => 'Test income',
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherIncomeAccount = $this->createAccount($tenantB, '4100', 'Other SACCO income', 'income');
        $otherCashAccount = $this->createAccount($tenantB, '1010', 'Other SACCO cash', 'asset');
        $otherJournalId = DB::table('journal_entries')->insertGetId([
            'tenant_id' => $tenantB->id,
            'reference' => 'OTHER-REPORT-001',
            'business_date' => '2026-10-20',
            'description' => 'Other SACCO income',
            'created_by' => $otherAdmin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('journal_lines')->insert([
            ['tenant_id' => $tenantB->id, 'journal_entry_id' => $otherJournalId, 'account_id' => $otherCashAccount, 'debit' => '90000.00', 'credit' => '0.00', 'currency' => 'UGX'],
            ['tenant_id' => $tenantB->id, 'journal_entry_id' => $otherJournalId, 'account_id' => $otherIncomeAccount, 'debit' => '0.00', 'credit' => '90000.00', 'currency' => 'UGX'],
        ]);
        DB::table('journal_lines')->insert([
            ['tenant_id' => $tenantA->id, 'journal_entry_id' => $journalId, 'account_id' => $cashAccountId, 'debit' => '1000.11', 'credit' => '0.00', 'currency' => 'UGX'],
            ['tenant_id' => $tenantA->id, 'journal_entry_id' => $journalId, 'account_id' => $incomeAccount, 'debit' => '0.00', 'credit' => '1000.11', 'currency' => 'UGX'],
            ['tenant_id' => $tenantA->id, 'journal_entry_id' => $journalId, 'account_id' => $expenseAccount, 'debit' => '300.02', 'credit' => '0.00', 'currency' => 'UGX'],
            ['tenant_id' => $tenantA->id, 'journal_entry_id' => $journalId, 'account_id' => $cashAccountId, 'debit' => '0.00', 'credit' => '300.02', 'currency' => 'UGX'],
        ]);
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantA->id,
            'user_id' => $admin->id,
            'action' => 'tenant-a.event',
            'created_at' => now(),
        ]);
        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantB->id,
            'user_id' => $otherAdmin->id,
            'action' => 'tenant-b.secret-event',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('reports.index', [
            'from' => '2026-10-20',
            'to' => '2026-10-20',
        ]))->assertOk()
            ->assertSee('1,000.11')
            ->assertSee('700.09')
            ->assertDontSee('tenant-b.secret-event');

        $auditCsv = $this->get(route('reports.export', ['dataset' => 'audit']));
        $auditCsv->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('tenant-a.event', $auditCsv->streamedContent());
        $this->assertStringNotContainsString('tenant-b.secret-event', $auditCsv->streamedContent());

        $ledgerCsv = $this->get(route('reports.export', ['dataset' => 'ledger', 'from' => '2026-10-20']));
        $ledgerCsv->assertOk();
        $this->assertStringContainsString('REPORT-001', $ledgerCsv->streamedContent());
        $this->assertStringContainsString('1000.11', $ledgerCsv->streamedContent());
        $this->assertStringNotContainsString('OTHER-REPORT-001', $ledgerCsv->streamedContent());
    }

    public function test_non_admin_without_reporting_permission_cannot_download_financial_records(): void
    {
        $cashier = User::factory()->create([
            'role' => 'cashier',
            'is_active' => true,
        ]);

        $this->actingAs($cashier)
            ->get(route('reports.index'))
            ->assertForbidden();
        $this->get(route('reports.export', ['dataset' => 'members']))
            ->assertForbidden();
    }

    private function createAccount(Tenant $tenant, string $code, string $name, string $type): int
    {
        return DB::table('chart_of_accounts')->insertGetId([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
