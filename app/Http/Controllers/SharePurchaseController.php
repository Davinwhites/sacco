<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SharePurchaseController extends Controller
{
    public function memberIndex(Request $request, TenantContext $tenantContext): View
    {
        $member = $request->user()->member()
            ->where('tenant_id', $tenantContext->id())
            ->firstOrFail();
        $shareAccount = DB::table('share_accounts')
            ->where('tenant_id', $tenantContext->id())
            ->where('member_id', $member->id)
            ->first(['balance', 'units']);
        $accounts = $member->savingsAccounts()
            ->where('status', 'active')
            ->orderBy('account_no')
            ->get(['id', 'account_no', 'balance']);
        $requests = DB::table('share_purchase_requests')
            ->where('tenant_id', $tenantContext->id())
            ->where('member_id', $member->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['units', 'unit_price', 'total_amount', 'payment_method', 'status', 'created_at']);
        $sharePrice = Tenant::query()->whereKey($tenantContext->id())->value('share_price');

        return view('portal.shares', compact('member', 'shareAccount', 'accounts', 'requests', 'sharePrice'));
    }

    public function store(Request $request, TenantContext $tenantContext, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'units' => ['required', 'integer', 'min:1', 'max:1000'],
            'payment_method' => ['required', 'in:mobile_money,savings'],
            'payment_reference' => ['required_if:payment_method,mobile_money', 'nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._-]+$/'],
            'savings_account_id' => ['required_if:payment_method,savings', 'nullable', 'integer'],
        ]);
        $member = $request->user()->member()
            ->where('tenant_id', $tenantContext->id())
            ->where('status', 'active')
            ->firstOrFail();
        $tenant = Tenant::query()->whereKey($tenantContext->id())->where('is_active', true)->firstOrFail();
        if (! $tenant->share_price || bccomp((string) $tenant->share_price, '0', 2) <= 0) {
            throw ValidationException::withMessages([
                'units' => 'Share purchases are not available until the SACCO administrator sets the share price.',
            ]);
        }

        $savingsAccountId = null;
        if ($data['payment_method'] === 'savings') {
            $savingsAccount = $member->savingsAccounts()
                ->where('tenant_id', $tenantContext->id())
                ->where('status', 'active')
                ->whereKey($data['savings_account_id'])
                ->first();
            if (! $savingsAccount) {
                throw ValidationException::withMessages([
                    'savings_account_id' => 'Choose one of your active savings accounts.',
                ]);
            }
            $savingsAccountId = $savingsAccount->id;
        }

        $total = bcmul((string) $tenant->share_price, (string) $data['units'], 2);
        $purchaseId = DB::transaction(function () use ($data, $member, $tenantContext, $request, $tenant, $total, $savingsAccountId): int {
            $existing = DB::table('share_purchase_requests')
                ->where('tenant_id', $tenantContext->id())
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing) {
                abort_unless((int) $existing->requested_by === (int) $request->user()->id, 404);

                return (int) $existing->id;
            }

            return DB::table('share_purchase_requests')->insertGetId([
                'tenant_id' => $tenantContext->id(),
                'member_id' => $member->id,
                'requested_by' => $request->user()->id,
                'idempotency_key' => $data['idempotency_key'],
                'units' => $data['units'],
                'unit_price' => $tenant->share_price,
                'total_amount' => $total,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'savings_account_id' => $savingsAccountId,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $audit->log(
            'shares.purchase.requested',
            (int) $request->user()->id,
            'share_purchase_request',
            $purchaseId,
            $member->member_no,
            after: [
                'units' => (int) $data['units'],
                'total_amount' => $total,
                'payment_method' => $data['payment_method'],
            ],
        );

        return redirect()->route('portal.shares.index')
            ->with('status', 'Your share purchase request is pending staff payment verification. No payment or shares are posted yet.');
    }

    public function settings(Request $request, TenantContext $tenantContext): View
    {
        $tenant = Tenant::query()->whereKey($tenantContext->id())->firstOrFail();
        $liabilityAccounts = DB::table('chart_of_accounts')
            ->where('tenant_id', $tenantContext->id())
            ->where('type', 'liability')
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['code', 'name']);

        return view('shares.settings', compact('tenant', 'liabilityAccounts'));
    }

    public function updateSettings(Request $request, TenantContext $tenantContext, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'share_price' => ['required', 'numeric', 'gt:0', 'max:9999999999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'share_capital_account_code' => ['required', 'string', 'max:20'],
        ]);
        $account = DB::table('chart_of_accounts')
            ->where('tenant_id', $tenantContext->id())
            ->where('code', $data['share_capital_account_code'])
            ->where('type', 'liability')
            ->where('is_active', true)
            ->first();
        if (! $account) {
            throw ValidationException::withMessages([
                'share_capital_account_code' => 'Select an active liability account from this SACCO chart of accounts.',
            ]);
        }

        $tenant = Tenant::query()->whereKey($tenantContext->id())->firstOrFail();
        $before = [
            'share_price' => $tenant->share_price,
            'share_capital_account_code' => $tenant->share_capital_account_code,
        ];
        $tenant->forceFill([
            'share_price' => $data['share_price'],
            'share_capital_account_code' => $data['share_capital_account_code'],
        ])->save();
        $audit->log(
            'shares.settings.updated',
            (int) $request->user()->id,
            Tenant::class,
            (int) $tenant->id,
            $tenant->code,
            before: $before,
            after: [
                'share_price' => $tenant->share_price,
                'share_capital_account_code' => $tenant->share_capital_account_code,
            ],
        );

        return redirect()->route('shares.settings')->with('status', 'Share price and share-capital account settings updated.');
    }

    public function staffIndex(TenantContext $tenantContext): View
    {
        $requests = DB::table('share_purchase_requests as requests')
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'requests.member_id')
                    ->on('members.tenant_id', '=', 'requests.tenant_id');
            })
            ->leftJoin('users as requesters', function ($join): void {
                $join->on('requesters.id', '=', 'requests.requested_by')
                    ->on('requesters.tenant_id', '=', 'requests.tenant_id');
            })
            ->where('requests.tenant_id', $tenantContext->id())
            ->orderByRaw("CASE WHEN requests.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('requests.created_at')
            ->limit(100)
            ->get([
                'requests.id',
                'requests.units',
                'requests.unit_price',
                'requests.total_amount',
                'requests.payment_method',
                'requests.payment_reference',
                'requests.status',
                'requests.created_at',
                'members.full_name as member_name',
                'members.member_no',
                'requesters.name as requester_name',
            ]);

        return view('shares.purchases', compact('requests'));
    }

    public function post(
        Request $request,
        int $purchaseId,
        TenantContext $tenantContext,
        JournalService $journals,
        AuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validate([
            'verification_note' => ['required', 'string', 'min:5', 'max:500'],
            'payment_verified' => ['required', 'accepted'],
        ]);
        $tenantId = $tenantContext->id();

        DB::transaction(function () use ($request, $purchaseId, $tenantId, $journals, $audit, $data): void {
            $purchase = DB::table('share_purchase_requests')
                ->where('tenant_id', $tenantId)
                ->where('id', $purchaseId)
                ->lockForUpdate()
                ->first();
            if (! $purchase || $purchase->status !== 'pending') {
                throw ValidationException::withMessages([
                    'purchase' => 'This request is not pending and cannot be posted.',
                ]);
            }
            $member = Member::withoutGlobalScopes()->whereKey($purchase->member_id)
                ->where('tenant_id', $tenantId)->lockForUpdate()->firstOrFail();
            if ($member->status !== 'active') {
                throw ValidationException::withMessages([
                    'purchase' => 'Shares cannot be posted for an inactive member.',
                ]);
            }

            $tenant = Tenant::query()->whereKey($tenantId)->firstOrFail();
            $shareAccountCode = $tenant->share_capital_account_code;
            $shareAccountIsValid = DB::table('chart_of_accounts')
                ->where('tenant_id', $tenantId)
                ->where('code', $shareAccountCode)
                ->where('type', 'liability')
                ->where('is_active', true)
                ->exists();
            if (! $shareAccountIsValid) {
                throw ValidationException::withMessages([
                    'purchase' => 'Configure an active share-capital liability account before posting purchases.',
                ]);
            }

            $reference = 'SP-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
            if ($purchase->payment_method === 'mobile_money') {
                $cashAccountIsValid = DB::table('chart_of_accounts')
                    ->where('tenant_id', $tenantId)
                    ->where('code', $tenant->cash_account_code)
                    ->where('type', 'asset')
                    ->where('is_active', true)
                    ->exists();
                if (! $cashAccountIsValid) {
                    throw ValidationException::withMessages([
                        'purchase' => 'Configure an active cash or mobile-money clearing asset account before posting this payment.',
                    ]);
                }
                $journalLines = [
                    ['account_code' => $tenant->cash_account_code, 'debit' => $purchase->total_amount],
                    ['account_code' => $shareAccountCode, 'credit' => $purchase->total_amount],
                ];
            } elseif ($purchase->payment_method === 'savings') {
                $savingsAccount = DB::table('savings_accounts')
                    ->where('id', $purchase->savings_account_id)
                    ->where('tenant_id', $tenantId)
                    ->where('member_id', $member->id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first();
                if (! $savingsAccount || bccomp((string) $savingsAccount->balance, (string) $purchase->total_amount, 2) < 0) {
                    throw ValidationException::withMessages([
                        'purchase' => 'The selected savings account is unavailable or no longer has enough funds.',
                    ]);
                }
                $journalLines = [
                    ['account_code' => $tenant->member_savings_account_code, 'debit' => $purchase->total_amount],
                    ['account_code' => $shareAccountCode, 'credit' => $purchase->total_amount],
                ];
            } else {
                throw ValidationException::withMessages([
                    'purchase' => 'This payment method cannot be posted.',
                ]);
            }

            $journalId = $journals->post(
                $reference,
                now()->toDateString(),
                "Share purchase for {$member->member_no}",
                $journalLines,
                (int) $request->user()->id,
            );

            if ($purchase->payment_method === 'savings') {
                $beforeBalance = (string) $savingsAccount->balance;
                $afterBalance = bcsub($beforeBalance, (string) $purchase->total_amount, 2);
                DB::table('savings_accounts')->where('id', $savingsAccount->id)->update([
                    'balance' => $afterBalance,
                    'updated_at' => now(),
                ]);
                DB::table('savings_transactions')->insert([
                    'tenant_id' => $tenantId,
                    'reference' => 'SW-'.now()->format('Ymd').'-'.Str::upper(Str::random(8)),
                    'idempotency_key' => 'share-purchase-'.$purchase->id,
                    'savings_account_id' => $savingsAccount->id,
                    'type' => 'withdrawal',
                    'amount' => $purchase->total_amount,
                    'currency' => $tenant->currency,
                    'business_date' => now()->toDateString(),
                    'journal_entry_id' => $journalId,
                    'reason' => 'Share purchase '.$reference,
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $audit->log(
                    'savings.transaction.share_purchase.posted',
                    (int) $request->user()->id,
                    'share_purchase_request',
                    (int) $purchase->id,
                    $reference,
                    before: ['balance' => $beforeBalance],
                    after: ['balance' => $afterBalance, 'amount' => $purchase->total_amount],
                );
            }

            $shareAccount = DB::table('share_accounts')
                ->where('tenant_id', $tenantId)
                ->where('member_id', $member->id)
                ->lockForUpdate()
                ->first();
            if (! $shareAccount) {
                $shareAccountId = DB::table('share_accounts')->insertGetId([
                    'tenant_id' => $tenantId,
                    'member_id' => $member->id,
                    'units' => 0,
                    'balance' => '0.00',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $shareAccount = DB::table('share_accounts')->where('id', $shareAccountId)->first();
            }
            DB::table('share_accounts')->where('id', $shareAccount->id)->update([
                'units' => (int) $shareAccount->units + (int) $purchase->units,
                'balance' => bcadd((string) $shareAccount->balance, (string) $purchase->total_amount, 2),
                'updated_at' => now(),
            ]);
            DB::table('share_transactions')->insert([
                'tenant_id' => $tenantId,
                'reference' => $reference,
                'idempotency_key' => 'share-purchase-'.$purchase->id,
                'share_account_id' => $shareAccount->id,
                'type' => 'purchase',
                'amount' => $purchase->total_amount,
                'business_date' => now()->toDateString(),
                'journal_entry_id' => $journalId,
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('share_purchase_requests')->where('id', $purchase->id)->update([
                'status' => 'posted',
                'journal_entry_id' => $journalId,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['verification_note'],
                'updated_at' => now(),
            ]);
            $audit->log(
                'shares.purchase.posted',
                (int) $request->user()->id,
                'share_purchase_request',
                (int) $purchase->id,
                $reference,
                $data['verification_note'],
                after: [
                    'units' => (int) $purchase->units,
                    'amount' => $purchase->total_amount,
                    'payment_method' => $purchase->payment_method,
                ],
            );
        });

        return redirect()->route('shares.purchases.index')->with('status', 'Payment verified and share purchase posted to the ledger.');
    }

    public function reject(Request $request, int $purchaseId, TenantContext $tenantContext, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'review_note' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        DB::transaction(function () use ($request, $purchaseId, $tenantContext, $audit, $data): void {
            $purchase = DB::table('share_purchase_requests')
                ->where('tenant_id', $tenantContext->id())
                ->where('id', $purchaseId)
                ->lockForUpdate()
                ->first();
            if (! $purchase || $purchase->status !== 'pending') {
                throw ValidationException::withMessages([
                    'purchase' => 'This request is not pending and cannot be rejected.',
                ]);
            }

            DB::table('share_purchase_requests')->where('id', $purchase->id)->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'],
                'updated_at' => now(),
            ]);
            $audit->log(
                'shares.purchase.rejected',
                (int) $request->user()->id,
                'share_purchase_request',
                (int) $purchase->id,
                (string) $purchase->member_id,
                $data['review_note'],
                after: ['status' => 'rejected'],
            );
        });

        return redirect()->route('shares.purchases.index')->with('status', 'Share purchase request rejected. No funds or shares were posted.');
    }
}
