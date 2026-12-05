<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoanRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_configures_product_member_submits_estimate_and_admin_reviews_request(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);
        $creditApprover = User::factory()->create([
            'tenant_id' => $administrator->tenant_id,
            'role' => 'credit_approver',
            'is_active' => true,
        ]);
        $finalDueDate = CarbonImmutable::today()->addMonthsNoOverflow(3)->toDateString();

        $this->actingAs($administrator)->post(route('loan-products.store'), [
            'name' => 'Youth Development',
            'description' => 'Financing for approved youth business projects.',
            'min_amount' => '1000.00',
            'max_amount' => '50000.00',
            'annual_penalty_rate_percent' => '20.0000',
            'compulsory_guarantors' => 2,
            'requires_crb' => '1',
            'disburse_to_phone' => '0',
            'annual_rate_percent' => '12.0000',
            'interest_method' => 'flat',
            'max_instalments' => 12,
            'expected_repayment_date' => $finalDueDate,
            'effective_from' => today()->toDateString(),
        ])->assertRedirect(route('loan-products.index'));

        $this->get(route('loan-products.index'))
            ->assertOk()
            ->assertSee('Youth Development')
            ->assertSee('12%')
            ->assertSee('Penalty 20%')
            ->assertSee('2 compulsory guarantors')
            ->assertSee('CRB required')
            ->assertSee('Flat');
        $version = DB::table('loan_product_versions')->first();
        $this->assertSame('Financing for approved youth business projects.', $version->description);
        $this->assertSame(0, bccomp((string) $version->annual_penalty_rate_percent, '20.0000', 4));
        $this->assertSame(2, (int) $version->compulsory_guarantors);
        $this->assertSame(1, (int) $version->requires_crb);
        $this->assertSame(0, (int) $version->disburse_to_phone);
        $member = Member::query()->create([
            'tenant_id' => $administrator->tenant_id,
            'member_no' => 'LOAN-REQUEST-001',
            'full_name' => 'Loan Request Member',
            'joined_at' => today()->toDateString(),
            'status' => 'active',
        ]);
        $memberUser = User::factory()->create([
            'tenant_id' => $administrator->tenant_id,
            'role' => 'member',
            'member_id' => $member->id,
            'is_active' => true,
        ]);
        $this->flushSession();
        $this->actingAs($memberUser)->get(route('portal.loans'))
            ->assertOk()
            ->assertSee('Financing for approved youth business projects.')
            ->assertSee('Annual penalty rate')
            ->assertSee('20.00%')
            ->assertSee('Compulsory guarantors')
            ->assertSee('2')
            ->assertSee('Requires CRB')
            ->assertSee('Yes')
            ->assertSee('Disburse to phone')
            ->assertSee('No')
            ->assertSee('Manual');
        $form = [
            'product_id' => $version->id,
            'amount' => '12000.00',
            'due_date' => CarbonImmutable::today()->addMonthsNoOverflow(2)->toDateString(),
            'reason' => 'Purchase equipment for my small business.',
        ];

        $this->flushSession();
        $this->actingAs($memberUser)
            ->post(route('portal.loan.quote'), $form)
            ->assertOk()
            ->assertSee('Estimated total repayment')
            ->assertSee('12,360.00 UGX')
            ->assertSee('3 monthly instalments')
            ->assertSee('Purchase equipment for my small business.')
            ->assertSee(CarbonImmutable::parse($finalDueDate)->format('d M Y'));

        $this->post(route('portal.loan.store'), $form)
            ->assertRedirect(route('portal.home'));
        $application = DB::table('loan_applications')->first();
        $this->assertSame('pending_approval', $application->status);
        $this->assertSame(0, bccomp((string) $application->quoted_total, '12360.00', 2));
        $this->assertSame(0, bccomp((string) $application->quoted_interest, '360.00', 2));
        $this->assertSame($finalDueDate, $application->requested_due_date);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'loan.application.submitted',
            'subject_id' => $application->id,
        ]);

        $this->flushSession();
        $this->actingAs($administrator)
            ->get(route('loan-applications.index'))
            ->assertOk()
            ->assertSee('Loan Request Member')
            ->assertSee('Purchase equipment for my small business.')
            ->assertSee('12,360.00 UGX estimated')
            ->assertSee('Approve request for separate disbursement review');
        $this->post(route('loan-applications.decision', $application->id), [
            'decision' => 'approved',
        ])->assertRedirect(route('loan-applications.index'));
        $this->assertDatabaseHas('loan_applications', [
            'id' => $application->id,
            'status' => 'approved',
            'decided_by' => $administrator->id,
        ]);
        $this->post(route('loan-applications.disbursement-decision', $application->id), [
            'decision' => 'approved',
            'disbursed_on' => today()->toDateString(),
        ])->assertForbidden();
        $this->assertDatabaseCount('loans', 0);

        DB::table('loan_applications')->where('id', $application->id)
            ->update(['decided_by' => $creditApprover->id]);
        $this->flushSession();
        $this->actingAs($creditApprover)
            ->post(route('loan-applications.disbursement-decision', $application->id), [
                'decision' => 'approved',
                'disbursed_on' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('decision');
        $this->assertDatabaseCount('loans', 0);
        DB::table('loan_applications')->where('id', $application->id)
            ->update(['decided_by' => $administrator->id]);

        $this->flushSession();
        $this->actingAs($creditApprover)
            ->get(route('loan-applications.index'))
            ->assertOk()
            ->assertSee('Loan Request Member')
            ->assertSee('Approve and disburse');
        $this->post(route('loan-applications.disbursement-decision', $application->id), [
            'decision' => 'approved',
            'disbursed_on' => today()->toDateString(),
        ])->assertRedirect(route('loan-applications.index'));
        $this->assertDatabaseHas('loan_applications', [
            'id' => $application->id,
            'status' => 'disbursed',
            'decided_by' => $administrator->id,
            'disbursement_decided_by' => $creditApprover->id,
        ]);
        $loan = DB::table('loans')->where('loan_application_id', $application->id)->firstOrFail();
        $this->assertSame('active', $loan->status);
        $this->assertDatabaseCount('loan_schedules', 3);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'loan.disbursed',
            'reference' => $loan->loan_no,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'loan.disbursement.approved',
            'user_id' => $creditApprover->id,
            'subject_id' => $application->id,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'id' => $loan->disbursement_journal_id,
            'description' => "Loan disbursement {$loan->loan_no} to application {$application->id}",
        ]);

        $this->flushSession();
        $this->actingAs($memberUser)
            ->get(route('portal.home'))
            ->assertOk()
            ->assertSee('Loan given')
            ->assertSee($loan->loan_no)
            ->assertSee('12,360.00');

        $this->flushSession();
        $this->actingAs($administrator)
            ->get(route('loan-applications.index'))
            ->assertOk()
            ->assertSee('Loan given')
            ->assertSee($loan->loan_no);
    }

    public function test_member_cannot_request_amount_outside_admin_configured_product_limits(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $this->actingAs($administrator)->post(route('loan-products.store'), [
            'name' => 'Small Loan',
            'min_amount' => '1000.00',
            'max_amount' => '5000.00',
            'annual_rate_percent' => '10',
            'interest_method' => 'reducing',
            'max_instalments' => 6,
            'expected_repayment_date' => CarbonImmutable::today()->addMonthsNoOverflow(2)->toDateString(),
            'effective_from' => today()->toDateString(),
        ])->assertRedirect();

        $version = DB::table('loan_product_versions')->first();
        $member = Member::query()->create([
            'tenant_id' => $administrator->tenant_id,
            'member_no' => 'LOAN-REQUEST-002',
            'full_name' => 'Another Member',
            'joined_at' => today()->toDateString(),
            'status' => 'active',
        ]);
        $memberUser = User::factory()->create([
            'tenant_id' => $administrator->tenant_id,
            'role' => 'member',
            'member_id' => $member->id,
            'is_active' => true,
        ]);

        $this->actingAs($memberUser)->post(route('portal.loan.quote'), [
            'product_id' => $version->id,
            'amount' => '6000.00',
            'due_date' => CarbonImmutable::today()->addMonthsNoOverflow(2)->toDateString(),
            'reason' => 'Buy supplies for the shop.',
        ])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('loan_applications', 0);
    }

    public function test_member_can_calculate_a_repayment_plan_for_the_selected_final_date(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $finalDueDate = CarbonImmutable::today()->addMonthsNoOverflow(3)->day(15)->toDateString();
        $this->actingAs($administrator)->post(route('loan-products.store'), [
            'name' => 'Flexible Due Date Loan',
            'min_amount' => '1000.00',
            'max_amount' => '50000.00',
            'annual_rate_percent' => '12',
            'interest_method' => 'flat',
            'max_instalments' => 12,
            'expected_repayment_date' => $finalDueDate,
            'effective_from' => today()->toDateString(),
        ])->assertRedirect();
        $version = DB::table('loan_product_versions')->first();
        $member = Member::query()->create([
            'tenant_id' => $administrator->tenant_id,
            'member_no' => 'LOAN-FLEX-DATE-001',
            'full_name' => 'Flexible Date Member',
            'joined_at' => today()->toDateString(),
            'status' => 'active',
        ]);
        $memberUser = User::factory()->create([
            'tenant_id' => $administrator->tenant_id,
            'role' => 'member',
            'member_id' => $member->id,
            'is_active' => true,
        ]);
        $this->actingAs($memberUser)->post(route('portal.loan.quote'), [
            'product_id' => $version->id,
            'amount' => '12000.00',
            'due_date' => $finalDueDate,
            'reason' => 'Purchase equipment for my small business.',
        ])->assertOk()
            ->assertSee('Estimated repayment schedule')
            ->assertSee(CarbonImmutable::parse($finalDueDate)->format('d M Y'));
    }

    public function test_admin_can_derive_reducing_rate_from_the_target_monthly_payment(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $this->actingAs($administrator)->post(route('loan-products.store'), [
            'name' => 'Target Payment Product',
            'min_amount' => '1000.00',
            'max_amount' => '20000.00',
            'rate_mode' => 'target_payment',
            'interest_method' => 'reducing',
            'payment_frequency' => 'monthly',
            'max_instalments' => 12,
            'pricing_principal' => '10000.00',
            'target_payment_amount' => '888.49',
            'pricing_instalments' => 12,
            'expected_repayment_date' => CarbonImmutable::today()->addMonthsNoOverflow(12)->toDateString(),
            'effective_from' => today()->toDateString(),
        ])->assertRedirect(route('loan-products.index'));

        $version = DB::table('loan_product_versions')->first();
        $this->assertEqualsWithDelta(12, (float) $version->annual_rate_percent, 0.02);
        $this->assertSame('monthly', $version->payment_frequency);
        $this->assertSame(0, bccomp((string) $version->pricing_principal, '10000.00', 2));
        $this->assertSame(0, bccomp((string) $version->target_payment_amount, '888.49', 2));
        $this->assertSame(12, (int) $version->pricing_instalments);
    }

    public function test_member_cannot_use_a_loan_product_from_another_tenant(): void
    {
        $administrator = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $this->actingAs($administrator)->post(route('loan-products.store'), [
            'name' => 'Tenant A product',
            'min_amount' => '1000.00',
            'max_amount' => '10000.00',
            'annual_rate_percent' => '10',
            'interest_method' => 'flat',
            'max_instalments' => 6,
            'expected_repayment_date' => CarbonImmutable::today()->addMonthsNoOverflow(2)->toDateString(),
            'effective_from' => today()->toDateString(),
        ])->assertRedirect();
        $version = DB::table('loan_product_versions')->first();

        $otherTenant = Tenant::query()->create([
            'code' => 'OTHER-LOAN',
            'name' => 'Other Loan SACCO',
            'currency' => 'UGX',
        ]);
        $otherMember = Member::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $otherTenant->id,
            'member_no' => 'OTHER-LOAN-MEMBER',
            'full_name' => 'Other Tenant Member',
            'joined_at' => today()->toDateString(),
            'status' => 'active',
        ]);
        $otherUser = User::factory()->create([
            'tenant_id' => $otherTenant->id,
            'role' => 'member',
            'member_id' => $otherMember->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($otherUser)->post(route('portal.loan.quote'), [
            'product_id' => $version->id,
            'amount' => '2000.00',
            'due_date' => CarbonImmutable::today()->addMonthsNoOverflow(2)->toDateString(),
            'reason' => 'Buy equipment for my business.',
        ]);
        $response->assertStatus(302);
        $response->assertSessionHasErrors('product_id');
        $this->assertDatabaseCount('loan_applications', 0);
    }
}
