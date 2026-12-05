<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Member;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\User;
use App\Services\Savings\SavingsService;
use App\Services\Savings\WithdrawalWorkflowService;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WithdrawalApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private User $approver;

    private SavingsAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsSeeder::class);
        $this->cashier = User::factory()->create(['role' => 'cashier', 'is_active' => true]);
        $this->approver = User::factory()->create(['role' => 'credit_approver', 'is_active' => true]);
        $member = Member::create([
            'member_no' => 'M-WITHDRAW',
            'full_name' => 'Withdrawal Test',
            'joined_at' => '2026-10-20',
        ]);
        $this->account = SavingsAccount::create([
            'member_id' => $member->id,
            'account_no' => 'S-WITHDRAW',
        ]);

        app(SavingsService::class)->deposit(
            (int) $this->account->id,
            '100.00',
            'opening-test-deposit',
            '2026-10-20',
            (int) $this->cashier->id,
        );
    }

    public function test_cashier_request_does_not_post_until_a_different_approver_approves(): void
    {
        $this->actingAs($this->cashier)->post(route('withdrawals.request', $this->account), [
            'amount' => '30.00',
            'business_date' => '2026-10-20',
            'idempotency_key' => 'withdrawal-request-1',
            'reason' => 'Member request',
        ])->assertRedirect(route('savings.show', $this->account));

        $this->assertSame('100.00', $this->account->fresh()->balance);
        $this->assertDatabaseHas('approval_requests', [
            'type' => 'savings_withdrawal',
            'status' => 'pending',
            'requested_by' => $this->cashier->id,
        ]);

        $approval = ApprovalRequest::where('idempotency_key', 'withdrawal-request-1')->firstOrFail();
        $this->actingAs($this->approver)
            ->post(route('withdrawals.approve', $approval))
            ->assertRedirect(route('withdrawals.index'));

        $this->assertSame('70.00', $this->account->fresh()->balance);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'decided_by' => $this->approver->id,
        ]);
        $this->assertSame(2, SavingsTransaction::count());

        $this->post(route('withdrawals.approve', $approval))
            ->assertRedirect(route('withdrawals.index'));
        $this->assertSame(2, SavingsTransaction::count());
        $this->assertSame('70.00', $this->account->fresh()->balance);
    }

    public function test_member_can_request_withdrawal_from_their_portal_and_staff_approval_posts_it(): void
    {
        $member = $this->account->member;
        $memberUser = User::factory()->create([
            'tenant_id' => $member->tenant_id,
            'member_id' => $member->id,
            'name' => 'Withdrawal Portal Member',
            'role' => 'member',
            'is_active' => true,
        ]);

        $this->actingAs($memberUser)
            ->get(route('portal.home'))
            ->assertOk()
            ->assertSee('Request a withdrawal')
            ->assertSee('will not change until it is approved and posted.');

        $this->post(route('portal.withdrawal.request', $this->account), [
            'amount' => '30.00',
            'business_date' => '2026-10-20',
            'idempotency_key' => 'member-withdrawal-request-1',
            'reason' => 'School fees',
        ])->assertRedirect(route('portal.home'));

        $approval = ApprovalRequest::query()
            ->where('idempotency_key', 'member-withdrawal-request-1')
            ->firstOrFail();
        $this->assertSame('100.00', $this->account->fresh()->balance);
        $this->assertSame('pending', $approval->status);
        $this->assertSame($memberUser->id, $approval->requested_by);
        $this->get(route('portal.home'))->assertOk()->assertSee('Pending');

        $this->actingAs($this->approver)
            ->get(route('withdrawals.index'))
            ->assertOk()
            ->assertSee('Withdrawal Portal Member')
            ->assertSee('School fees');
        $this->post(route('withdrawals.approve', $approval))
            ->assertRedirect(route('withdrawals.index'));

        $this->assertSame('70.00', $this->account->fresh()->balance);
        $this->assertSame('approved', $approval->fresh()->status);
        $this->assertDatabaseHas('savings_transactions', [
            'savings_account_id' => $this->account->id,
            'type' => 'withdrawal',
            'amount' => '30.00',
            'created_by' => $this->approver->id,
        ]);
    }

    public function test_member_cannot_request_a_withdrawal_from_another_members_account(): void
    {
        $member = $this->account->member;
        $memberUser = User::factory()->create([
            'tenant_id' => $member->tenant_id,
            'member_id' => $member->id,
            'role' => 'member',
            'is_active' => true,
        ]);
        $otherMember = Member::query()->create([
            'member_no' => 'M-OTHER-WITHDRAW',
            'full_name' => 'Other Withdrawal Member',
            'joined_at' => today()->toDateString(),
        ]);
        $otherAccount = SavingsAccount::query()->create([
            'member_id' => $otherMember->id,
            'account_no' => 'S-OTHER-WITHDRAW',
        ]);

        $this->actingAs($memberUser)
            ->post(route('portal.withdrawal.request', $otherAccount), [
                'amount' => '10.00',
                'business_date' => '2026-10-20',
                'idempotency_key' => 'member-other-account-request',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('approval_requests', [
            'idempotency_key' => 'member-other-account-request',
        ]);
    }

    public function test_system_admin_can_approve_and_post_a_withdrawal_but_cannot_request_one(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $approval = app(WithdrawalWorkflowService::class)->request(
            (int) $this->account->id,
            '25.00',
            'admin-approval-request',
            '2026-10-20',
            (int) $this->cashier->id,
        );

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('withdrawals.index'))
            ->assertSee('Withdrawal approvals');
        $this->get(route('savings.show', $this->account))
            ->assertOk()
            ->assertDontSee('Request a withdrawal');
        $this->post(route('withdrawals.request', $this->account), [
            'amount' => '10.00',
            'business_date' => '2026-10-20',
            'idempotency_key' => 'admin-withdrawal-request',
        ])->assertForbidden();

        $this->post(route('withdrawals.approve', $approval))
            ->assertRedirect(route('withdrawals.index'));

        $this->assertSame('75.00', $this->account->fresh()->balance);
        $this->assertDatabaseHas('savings_transactions', [
            'savings_account_id' => $this->account->id,
            'type' => 'withdrawal',
            'amount' => '25.00',
        ]);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'decided_by' => $admin->id,
        ]);
    }

    public function test_approver_cannot_approve_their_own_withdrawal(): void
    {
        $approval = app(WithdrawalWorkflowService::class)->request(
            (int) $this->account->id,
            '20.00',
            'self-approval-request',
            '2026-10-20',
            (int) $this->approver->id,
        );

        $this->actingAs($this->approver)
            ->post(route('withdrawals.approve', $approval))
            ->assertForbidden();

        $this->assertSame('100.00', $this->account->fresh()->balance);
        $this->assertSame('pending', $approval->fresh()->status);
    }

    public function test_rejected_request_leaves_the_balance_unchanged(): void
    {
        $approval = app(WithdrawalWorkflowService::class)->request(
            (int) $this->account->id,
            '20.00',
            'rejected-request',
            '2026-10-20',
            (int) $this->cashier->id,
        );

        $this->actingAs($this->approver)
            ->post(route('withdrawals.reject', $approval), ['reason' => 'Supporting approval is missing'])
            ->assertRedirect(route('withdrawals.index'));

        $this->assertSame('100.00', $this->account->fresh()->balance);
        $this->assertSame('rejected', $approval->fresh()->status);
        $this->assertSame(1, DB::table('savings_transactions')->count());
    }

    public function test_approval_rechecks_funds_if_the_balance_changed_after_request(): void
    {
        $approval = app(WithdrawalWorkflowService::class)->request(
            (int) $this->account->id,
            '80.00',
            'stale-balance-request',
            '2026-10-20',
            (int) $this->cashier->id,
        );
        app(SavingsService::class)->withdraw(
            (int) $this->account->id,
            '50.00',
            'other-valid-withdrawal',
            '2026-10-20',
            (int) $this->cashier->id,
        );

        $this->actingAs($this->approver)
            ->post(route('withdrawals.approve', $approval))
            ->assertSessionHasErrors('approval');

        $this->assertSame('50.00', $this->account->fresh()->balance);
        $this->assertSame('pending', $approval->fresh()->status);
    }
}
