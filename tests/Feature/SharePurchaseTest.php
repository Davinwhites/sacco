<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SharePurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_share_request_is_pending_and_idempotent_until_staff_posts_it(): void
    {
        [$member, $memberUser] = $this->createMemberWithPortalUser();
        DB::table('tenants')->where('id', $member->tenant_id)->update(['share_price' => '10.00']);
        $idempotencyKey = (string) Str::uuid();
        $request = [
            'idempotency_key' => $idempotencyKey,
            'units' => 3,
            'payment_method' => 'mobile_money',
            'payment_reference' => 'MM-RECEIPT-103',
        ];

        $this->actingAs($memberUser)->post(route('portal.shares.store'), $request)
            ->assertRedirect(route('portal.shares.index'));
        $this->post(route('portal.shares.store'), $request)
            ->assertRedirect(route('portal.shares.index'));

        $purchase = DB::table('share_purchase_requests')->first();
        $this->assertNotNull($purchase);
        $this->assertSame(0, bccomp((string) $purchase->total_amount, '30.00', 2));
        $this->assertSame('pending', $purchase->status);
        $this->assertDatabaseCount('share_purchase_requests', 1);
        $this->assertDatabaseMissing('share_accounts', ['member_id' => $member->id]);
    }

    public function test_staff_posting_records_verified_share_purchase_once(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        [$member, $memberUser] = $this->createMemberWithPortalUser();
        DB::table('tenants')->where('id', $member->tenant_id)->update(['share_price' => '10.00']);
        $this->actingAs($memberUser)->post(route('portal.shares.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'units' => 2,
            'payment_method' => 'mobile_money',
            'payment_reference' => 'MM-RECEIPT-204',
        ])->assertRedirect(route('portal.shares.index'));
        $purchaseId = (int) DB::table('share_purchase_requests')->value('id');

        $this->flushSession();
        $staff = User::factory()->create([
            'tenant_id' => $member->tenant_id,
            'role' => 'system_admin',
            'is_active' => true,
        ]);
        $postData = [
            'payment_verified' => '1',
            'verification_note' => 'Receipt checked against the payment record.',
        ];

        $this->actingAs($staff)->post(route('shares.purchases.post', $purchaseId), $postData)
            ->assertRedirect(route('shares.purchases.index'));
        $this->post(route('shares.purchases.post', $purchaseId), $postData)
            ->assertSessionHasErrors('purchase');

        $this->assertDatabaseHas('share_purchase_requests', [
            'id' => $purchaseId,
            'status' => 'posted',
        ]);
        $this->assertDatabaseHas('share_accounts', [
            'tenant_id' => $member->tenant_id,
            'member_id' => $member->id,
            'units' => 2,
            'balance' => '20.00',
        ]);
        $this->assertDatabaseCount('share_transactions', 1);
    }

    /**
     * @return array{Member, User}
     */
    private function createMemberWithPortalUser(): array
    {
        $tenantId = (int) User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
        ])->tenant_id;
        $member = Member::create([
            'tenant_id' => $tenantId,
            'member_no' => 'M-SHARE-'.Str::upper(Str::random(8)),
            'full_name' => 'Share Purchase Member',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ]);
        $memberUser = User::factory()->create([
            'tenant_id' => $tenantId,
            'member_id' => $member->id,
            'role' => 'member',
            'is_active' => true,
        ]);

        return [$member, $memberUser];
    }
}
