<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Services\Savings\SavingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class SavingsPostingTest extends TestCase
{
    use RefreshDatabase;

    private SavingsAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $tenantId = DB::table('tenants')->where('code', 'ASIFIWE')->value('id');
        DB::table('chart_of_accounts')->insert([
            ['tenant_id' => $tenantId, 'code' => '1010', 'name' => 'Cash', 'type' => 'asset', 'is_control' => false, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'code' => '2010', 'name' => 'Member savings', 'type' => 'liability', 'is_control' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $m = Member::create(['member_no' => 'M0001', 'full_name' => 'Test Member', 'joined_at' => '2026-01-01']);
        $this->account = SavingsAccount::create(['member_id' => $m->id, 'account_no' => 'S0001']);
    }

    public function test_deposit_updates_balance_and_posts_balanced_journal(): void
    {
        app(SavingsService::class)->deposit($this->account->id, '50000.00', 'k1', '2026-10-20');
        $this->assertSame('50000.00', $this->account->fresh()->balance);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'savings.transaction.deposit.posted',
            'reference' => DB::table('savings_transactions')->value('reference'),
        ]);
        $this->assertSame(
            (string) DB::table('journal_lines')->sum('debit'),
            (string) DB::table('journal_lines')->sum('credit')
        );
    }

    public function test_retry_with_same_key_posts_once(): void
    {
        $s = app(SavingsService::class);
        $a = $s->deposit($this->account->id, '10000', 'dup', '2026-10-20');
        $b = $s->deposit($this->account->id, '10000', 'dup', '2026-10-20');
        $this->assertSame($a->id, $b->id);
        $this->assertSame('10000.00', $this->account->fresh()->balance);
    }

    public function test_overdraw_is_rejected_and_leaves_no_records(): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            app(SavingsService::class)->withdraw($this->account->id, '1.00', 'w1', '2026-10-20');
        } finally {
            $this->assertSame(0, DB::table('journal_entries')->count());
        }
    }

    public function test_suspended_members_cannot_post_savings_transactions(): void
    {
        $member = $this->account->member;
        $member->update(['status' => 'suspended']);

        $this->expectException(InvalidArgumentException::class);
        app(SavingsService::class)->deposit($this->account->id, '10.00', 'suspended-member-key', '2026-10-20');
    }
}
