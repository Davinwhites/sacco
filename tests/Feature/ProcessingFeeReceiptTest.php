<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\ProcessingFeeReceipt;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProcessingFeeReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_records_a_fee_receipt_with_borrower_collector_and_cashbook_journal(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);
        $member = Member::query()->create([
            'member_no' => 'FEE-MEMBER-001',
            'full_name' => 'Fee Receipt Member',
            'joined_at' => '2026-10-20',
            'status' => 'active',
        ]);

        $this->actingAs($cashier)
            ->get(route('processing-fees.index'))
            ->assertOk()
            ->assertSee('Record fee receipt')
            ->assertSee('Collected processing fees');

        $payload = [
            'member_id' => $member->id,
            'loan_reference' => 'LOAN-PENDING-001',
            'amount' => '25000.00',
            'business_date' => '2026-10-20',
            'idempotency_key' => '3e0d82fd-42fa-4bbf-a9fc-5b13c15cffb1',
        ];
        $this->post(route('processing-fees.store'), $payload)
            ->assertRedirect(route('processing-fees.index'));

        $receipt = ProcessingFeeReceipt::query()->firstOrFail();
        $this->assertSame('25000.00', $receipt->amount);
        $this->assertSame($cashier->id, $receipt->collected_by);
        $this->assertSame($member->id, $receipt->member_id);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $cashier->tenant_id,
            'user_id' => $cashier->id,
            'action' => 'loan.processing_fee.received',
            'reference' => $receipt->reference,
        ]);

        $lines = DB::table('journal_lines')
            ->where('journal_entry_id', $receipt->journal_entry_id)
            ->get();
        $this->assertCount(2, $lines);
        $this->assertSame(0, bccomp((string) $lines->firstWhere('debit', '>', 0)->debit, '25000.00', 2));
        $this->assertSame(0, bccomp((string) $lines->firstWhere('credit', '>', 0)->credit, '25000.00', 2));

        $this->post(route('processing-fees.store'), $payload)
            ->assertRedirect(route('processing-fees.index'));
        $this->assertSame(1, ProcessingFeeReceipt::query()->count());
        $this->assertSame(1, DB::table('journal_entries')->count());

        $this->get(route('processing-fees.index'))
            ->assertOk()
            ->assertSee('Fee Receipt Member')
            ->assertSee('LOAN-PENDING-001')
            ->assertSee($cashier->name);

        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $export = $this->actingAs($admin)
            ->get(route('reports.export', ['dataset' => 'processing-fees']))
            ->assertOk();
        $this->assertStringContainsString('LOAN-PENDING-001', $export->streamedContent());
        $this->assertStringContainsString($cashier->name, $export->streamedContent());
    }

    public function test_processing_fee_receipts_are_tenant_scoped_and_admins_cannot_collect_them(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $tenantA = Tenant::query()->where('code', 'ASIFIWE')->firstOrFail();
        $tenantB = Tenant::query()->create(['code' => 'FEEOTHER', 'name' => 'Other SACCO']);
        $admin = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $memberA = Member::query()->forceCreate([
            'tenant_id' => $tenantA->id,
            'member_no' => 'FEE-A-001',
            'full_name' => 'Tenant A Member',
            'joined_at' => '2026-10-20',
            'status' => 'active',
        ]);
        $memberB = Member::query()->forceCreate([
            'tenant_id' => $tenantB->id,
            'member_no' => 'FEE-B-001',
            'full_name' => 'Tenant B Member',
            'joined_at' => '2026-10-20',
            'status' => 'active',
        ]);
        $this->actingAs($admin)
            ->get(route('processing-fees.index'))
            ->assertOk()
            ->assertDontSee('Tenant B Member');

        $this->post(route('processing-fees.store'), [
            'member_id' => $memberA->id,
            'loan_reference' => 'LOAN-ADMIN-COLLECT',
            'amount' => '100.00',
            'business_date' => '2026-10-20',
            'idempotency_key' => 'cf509af8-546f-42a3-9f0b-d6fd6303b6ed',
        ])->assertForbidden();

        $this->assertSame(1, DB::table('members')->where('tenant_id', $tenantB->id)->count());
        $this->assertSame(0, ProcessingFeeReceipt::query()->count());
    }
}
