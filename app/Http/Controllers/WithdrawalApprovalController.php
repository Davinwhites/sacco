<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\SavingsAccount;
use App\Services\Savings\WithdrawalWorkflowService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WithdrawalApprovalController extends Controller
{
    public function index(TenantContext $tenantContext): View
    {
        $requests = DB::table('approval_requests')
            ->join('savings_accounts', 'approval_requests.subject_id', '=', 'savings_accounts.id')
            ->join('members', 'savings_accounts.member_id', '=', 'members.id')
            ->join('users as requesters', 'approval_requests.requested_by', '=', 'requesters.id')
            ->where('approval_requests.tenant_id', $tenantContext->id())
            ->whereColumn('savings_accounts.tenant_id', 'approval_requests.tenant_id')
            ->whereColumn('members.tenant_id', 'approval_requests.tenant_id')
            ->whereColumn('requesters.tenant_id', 'approval_requests.tenant_id')
            ->where('approval_requests.type', 'savings_withdrawal')
            ->where('approval_requests.subject_type', SavingsAccount::class)
            ->where('approval_requests.status', 'pending')
            ->select([
                'approval_requests.id',
                'approval_requests.amount',
                'approval_requests.business_date',
                'approval_requests.request_reason',
                'approval_requests.requested_by',
                'savings_accounts.account_no',
                'members.member_no',
                'members.full_name',
                'requesters.name as requester_name',
            ])
            ->orderBy('approval_requests.created_at')
            ->paginate(20);

        $posted = DB::table('savings_transactions as transactions')
            ->join('savings_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'transactions.savings_account_id')
                    ->on('accounts.tenant_id', '=', 'transactions.tenant_id');
            })
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'accounts.member_id')
                    ->on('members.tenant_id', '=', 'accounts.tenant_id');
            })
            ->leftJoin('users as posters', function ($join): void {
                $join->on('posters.id', '=', 'transactions.created_by')
                    ->on('posters.tenant_id', '=', 'transactions.tenant_id');
            })
            ->where('transactions.tenant_id', $tenantContext->id())
            ->where('transactions.type', 'withdrawal')
            ->orderByDesc('transactions.business_date')
            ->orderByDesc('transactions.id')
            ->select([
                'transactions.reference',
                'transactions.business_date',
                'transactions.amount',
                'transactions.reason',
                'members.member_no',
                'members.full_name',
                'accounts.account_no',
                'posters.name as posted_by',
            ])
            ->paginate(20, ['*'], 'posted_page');

        return view('withdrawals.index', compact('requests', 'posted'));
    }

    public function request(Request $request, int $account, WithdrawalWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'business_date' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $approval = $workflow->request(
            $account,
            $data['amount'],
            $data['idempotency_key'],
            $data['business_date'],
            (int) $request->user()->id,
            $data['reason'] ?? null,
        );

        return redirect()->route('savings.show', $account)->with(
            'status',
            "Withdrawal request {$approval->id} submitted for independent approval.",
        );
    }

    public function requestFromMember(
        Request $request,
        SavingsAccount $account,
        WithdrawalWorkflowService $workflow,
    ): RedirectResponse {
        $member = $request->user()->member()
            ->where('tenant_id', $request->user()->tenant_id)
            ->first();
        abort_unless($member && (int) $account->member_id === (int) $member->id, 404);

        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'business_date' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $approval = $workflow->request(
            (int) $account->id,
            $data['amount'],
            $data['idempotency_key'],
            $data['business_date'],
            (int) $request->user()->id,
            $data['reason'] ?? null,
        );

        return redirect()->route('portal.home')->with(
            'status',
            "Withdrawal request {$approval->id} submitted for independent approval. Your balance has not changed.",
        );
    }

    public function approve(ApprovalRequest $approval, Request $request, WithdrawalWorkflowService $workflow): RedirectResponse
    {
        $transaction = $workflow->approve((int) $approval->id, (int) $request->user()->id);

        return redirect()->route('withdrawals.index')->with(
            'status',
            "Withdrawal posted as {$transaction->reference}.",
        );
    }

    public function reject(ApprovalRequest $approval, Request $request, WithdrawalWorkflowService $workflow): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $workflow->reject((int) $approval->id, (int) $request->user()->id, $data['reason']);

        return redirect()->route('withdrawals.index')->with('status', 'Withdrawal request rejected.');
    }
}
