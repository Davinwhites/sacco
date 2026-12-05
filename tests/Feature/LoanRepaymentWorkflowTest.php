<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoanRepaymentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_records_a_payment_allocated_to_interest_then_principal_and_member_can_download_balance(): void
    {
        [$admin, $member, $loanId] = $this->createLoan();
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);
        $key = (string) Str::uuid();
        $payment = [
            'amount' => '150.00',
            'business_date' => today()->toDateString(),
            'reference' => 'CASH-RECEIPT-001',
            'idempotency_key' => $key,
        ];

        $this->actingAs($cashier)
            ->get(route('loan-repayments.index'))
            ->assertOk()
            ->assertSee('Loan balances')
            ->assertSee('1,110.00')
            ->assertSee('Record received payment');

        $this->post(route('loan-repayments.store', $loanId), $payment)
            ->assertRedirect(route('loan-repayments.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('loans', [
            'id' => $loanId,
            'principal_outstanding' => '960.00',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('loan_schedules', [
            'loan_id' => $loanId,
            'instalment_no' => 1,
            'interest_paid' => '100.00',
            'principal_paid' => '40.00',
        ]);
        $this->assertDatabaseHas('loan_schedules', [
            'loan_id' => $loanId,
            'instalment_no' => 2,
            'interest_paid' => '10.00',
            'principal_paid' => '0.00',
        ]);
        $this->assertDatabaseHas('repayment_allocations', [
            'component' => 'interest',
            'amount' => '100.00',
        ]);
        $this->assertDatabaseHas('repayment_allocations', [
            'component' => 'principal',
            'amount' => '40.00',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'loan.repayment.posted',
            'reference' => 'CASH-RECEIPT-001',
        ]);
        $this->assertSame(3, DB::table('journal_lines')->count());

        $this->post(route('loan-repayments.store', $loanId), $payment)
            ->assertRedirect(route('loan-repayments.index'));
        $this->assertDatabaseCount('loan_repayments', 1);
        $this->assertDatabaseCount('journal_entries', 2);

        $this->actingAs($admin);
        $repaymentExport = $this->get(route('reports.export', ['dataset' => 'loan-repayments']));
        $repaymentExport->assertOk();
        $this->assertStringContainsString('CASH-RECEIPT-001', $repaymentExport->streamedContent());
        $portfolioExport = $this->get(route('reports.export', ['dataset' => 'loan-portfolio']));
        $portfolioExport->assertOk();
        $this->assertStringContainsString(',960,0,960', $portfolioExport->streamedContent());

        $memberUser = User::factory()->create([
            'role' => 'member',
            'member_id' => $member->id,
            'is_active' => true,
        ]);
        $this->actingAs($memberUser)
            ->get(route('portal.home'))
            ->assertOk()
            ->assertSee('960.00')
            ->assertSee('CASH-RECEIPT-001')
            ->assertSee($cashier->name);

        $download = $this->get(route('portal.statement.full.download'));
        $download->assertOk();
        $statement = $download->streamedContent();
        $this->assertStringContainsString('Current loan balance remaining', $statement);
        $this->assertStringContainsString('960.00', $statement);
        $this->assertStringContainsString('CASH-RECEIPT-001', $statement);
        $this->assertStringContainsString($cashier->name, $statement);
    }

    public function test_repayment_cannot_exceed_the_total_loan_balance(): void
    {
        [$admin, , $loanId] = $this->createLoan();

        $this->actingAs($admin)
            ->from(route('loan-repayments.index'))
            ->post(route('loan-repayments.store', $loanId), [
                'amount' => '1110.01',
                'business_date' => today()->toDateString(),
                'reference' => 'OVERPAY-001',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('loan-repayments.index'))
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('loan_repayments', 0);
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_fully_paid_loan_is_removed_from_active_repayment_list(): void
    {
        [$admin, $member, $loanId] = $this->createLoan();

        $this->actingAs($admin)
            ->post(route('loan-repayments.store', $loanId), [
                'amount' => '1110.00',
                'business_date' => today()->toDateString(),
                'reference' => 'FINAL-RECEIPT-001',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertRedirect(route('loan-repayments.index'));

        $this->assertDatabaseHas('loans', [
            'id' => $loanId,
            'principal_outstanding' => '0.00',
            'status' => 'settled',
        ]);

        $this->actingAs($admin)
            ->get(route('loan-repayments.index'))
            ->assertOk()
            ->assertSee('No loans with outstanding balances')
            ->assertDontSee('Record received payment');

        $memberUser = User::factory()->create([
            'role' => 'member',
            'member_id' => $member->id,
            'is_active' => true,
        ]);
        $this->actingAs($memberUser)
            ->get(route('portal.home'))
            ->assertOk()
            ->assertSee('Fully repaid')
            ->assertSee('0.00 UGX');
    }

    public function test_read_only_staff_cannot_open_the_repayment_register(): void
    {
        $auditor = User::factory()->create(['role' => 'auditor', 'is_active' => true]);

        $this->actingAs($auditor)
            ->get(route('loan-repayments.index'))
            ->assertForbidden();
    }

    public function test_admin_can_issue_a_previously_approved_application_so_it_appears_in_repayments(): void
    {
        [$admin, $member, $existingLoanId] = $this->createLoan();
        DB::table('loans')->where('id', $existingLoanId)->update(['status' => 'settled']);
        $versionId = DB::table('loan_product_versions')->value('id');
        $applicationId = DB::table('loan_applications')->insertGetId([
            'tenant_id' => $admin->tenant_id,
            'member_id' => $member->id,
            'loan_product_version_id' => $versionId,
            'amount' => '120000.00',
            'instalments' => 2,
            'status' => 'approved',
            'prepared_by' => $admin->id,
            'quoted_total' => '120300.08',
            'quoted_interest' => '300.08',
            'quote_schedule' => json_encode([
                ['no' => 1, 'due_date' => today()->addMonth()->toDateString(), 'principal' => '59950.04', 'interest' => '200.00', 'total' => '60150.04', 'balance' => '60049.96'],
                ['no' => 2, 'due_date' => today()->addMonths(2)->toDateString(), 'principal' => '60049.96', 'interest' => '100.08', 'total' => '60150.04', 'balance' => '0.00'],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('loan-repayments.index'))
            ->assertOk()
            ->assertSee('Approved borrowers missing from repayments')
            ->assertSee('Repayment Test Member')
            ->assertSee('120,300.08')
            ->assertSee('Confirm given');

        $this->post(route('loan-repayments.issue-approved', $applicationId), [
            'disbursed_on' => today()->toDateString(),
        ])->assertRedirect(route('loan-repayments.index'))
            ->assertSessionHas('status');

        $loan = DB::table('loans')->where('loan_application_id', $applicationId)->firstOrFail();
        $this->assertDatabaseHas('loan_applications', [
            'id' => $applicationId,
            'status' => 'disbursed',
        ]);
        $this->assertDatabaseHas('loan_schedules', [
            'loan_id' => $loan->id,
            'instalment_no' => 1,
            'principal_due' => '59950.04',
            'interest_due' => '200.00',
        ]);

        $this->get(route('loan-repayments.index'))
            ->assertOk()
            ->assertSee($loan->loan_no)
            ->assertSee('Repayment Test Member');

        $this->post(route('loan-repayments.store', $loan->id), [
            'amount' => '120300.08',
            'business_date' => today()->toDateString(),
            'reference' => 'DEMO-FINAL-RECEIPT',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect(route('loan-repayments.index'));
        $this->assertDatabaseHas('loans', [
            'id' => $loan->id,
            'status' => 'settled',
            'principal_outstanding' => '0.00',
        ]);
        $this->get(route('loan-repayments.index'))
            ->assertOk()
            ->assertSee('No loans with outstanding balances')
            ->assertSee('DEMO-FINAL-RECEIPT');
    }

    public function test_cashier_cannot_issue_a_legacy_approved_loan(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);

        $this->actingAs($cashier)
            ->post(route('loan-repayments.issue-approved', 1), [
                'disbursed_on' => today()->toDateString(),
            ])
            ->assertForbidden();
    }

    /**
     * @return array{User,Member,int}
     */
    private function createLoan(): array
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $tenantId = (int) $admin->tenant_id;
        $member = Member::query()->create([
            'tenant_id' => $tenantId,
            'member_no' => 'REPAY-001',
            'full_name' => 'Repayment Test Member',
            'joined_at' => today()->toDateString(),
            'status' => 'active',
        ]);
        foreach ([
            ['1010', 'Cash', 'asset'],
            ['1300', 'Loan receivable', 'asset'],
            ['4010', 'Interest income', 'income'],
        ] as [$code, $name, $type]) {
            DB::table('chart_of_accounts')->insert([
                'tenant_id' => $tenantId,
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'is_control' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $productId = DB::table('loan_products')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Test loan',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $versionId = DB::table('loan_product_versions')->insertGetId([
            'tenant_id' => $tenantId,
            'loan_product_id' => $productId,
            'version' => 1,
            'min_amount' => '1000.00',
            'max_amount' => '1000.00',
            'annual_rate_percent' => '12.0000',
            'interest_method' => 'flat',
            'frequency' => 'monthly',
            'payment_frequency' => 'monthly',
            'max_instalments' => 2,
            'allocation_order' => json_encode(['interest', 'principal'], JSON_THROW_ON_ERROR),
            'rounding_scale' => 2,
            'effective_from' => today()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $applicationId = DB::table('loan_applications')->insertGetId([
            'tenant_id' => $tenantId,
            'member_id' => $member->id,
            'loan_product_version_id' => $versionId,
            'amount' => '1000.00',
            'instalments' => 2,
            'status' => 'disbursed',
            'prepared_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $disbursementJournalId = DB::table('journal_entries')->insertGetId([
            'tenant_id' => $tenantId,
            'reference' => 'DISB-TEST-001',
            'business_date' => today()->toDateString(),
            'description' => 'Test disbursement',
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $loanId = DB::table('loans')->insertGetId([
            'tenant_id' => $tenantId,
            'loan_no' => 'LN-REPAY-001',
            'loan_application_id' => $applicationId,
            'member_id' => $member->id,
            'principal' => '1000.00',
            'principal_outstanding' => '1000.00',
            'status' => 'active',
            'disbursement_journal_id' => $disbursementJournalId,
            'disbursed_on' => today()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([
            [1, '900.00', '100.00'],
            [2, '100.00', '10.00'],
        ] as [$number, $principal, $interest]) {
            DB::table('loan_schedules')->insert([
                'tenant_id' => $tenantId,
                'loan_id' => $loanId,
                'instalment_no' => $number,
                'due_date' => today()->addMonths($number)->toDateString(),
                'principal_due' => $principal,
                'interest_due' => $interest,
                'principal_paid' => '0.00',
                'interest_paid' => '0.00',
            ]);
        }

        return [$admin, $member, $loanId];
    }
}
