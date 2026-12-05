<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Services\Savings\SavingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/** NOT YET EXECUTED - written without a Laravel runtime. First task for the next agent: run and fix. */
class SavingsReversalTest extends TestCase
{
    use RefreshDatabase;

    public function test_reversal_is_linked_once_only_and_restores_balance(): void
    {
        $tenantId = DB::table('tenants')->where('code', 'ASIFIWE')->value('id');
        DB::table('chart_of_accounts')->insert([
            ['tenant_id' => $tenantId, 'code' => '1010', 'name' => 'Cash', 'type' => 'asset', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $tenantId, 'code' => '2010', 'name' => 'Savings', 'type' => 'liability', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $m = Member::create(['member_no' => 'M1', 'full_name' => 'T', 'joined_at' => '2026-01-01']);
        $a = SavingsAccount::create(['member_id' => $m->id, 'account_no' => 'S1']);
        $svc = app(SavingsService::class);
        $dep = $svc->deposit($a->id, '1000', 'd1', '2026-10-20');
        $rev = $svc->reverse($dep->id, 'Entered in error', 'r1', '2026-10-20');

        $this->assertSame('0.00', $a->fresh()->balance);
        $this->assertSame($dep->id, $rev->reversal_of_id);
        $this->assertSame($dep->journal_entry_id, (int) DB::table('journal_entries')->where('id', $rev->journal_entry_id)->value('reverses_id'));
        $this->expectException(InvalidArgumentException::class);
        $svc->reverse($dep->id, 'again', 'r2', '2026-10-20');
    }
}
