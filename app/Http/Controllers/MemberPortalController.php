<?php

namespace App\Http\Controllers;

use App\Domain\Security\PermissionMatrix;
use App\Models\SavingsAccount;
use App\Services\Loans\LoanBalanceService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MemberPortalController extends Controller
{
    public function index(Request $request, TenantContext $tenantContext, LoanBalanceService $loanBalances): View
    {
        $member = $request->user()->member()
            ->where('tenant_id', $tenantContext->id())
            ->first();
        abort_unless($member && $member->status !== 'closed', 403);

        $accounts = $member->savingsAccounts()->orderBy('account_no')->get();
        $withdrawableAccounts = $member->savingsAccounts()
            ->where('status', 'active')
            ->orderBy('account_no')
            ->get();
        $savingsBalance = $accounts->reduce(
            fn (string $total, SavingsAccount $account): string => bcadd($total, (string) $account->balance, 2),
            '0.00',
        );
        $shareAccount = DB::table('share_accounts')
            ->where('tenant_id', $tenantContext->id())
            ->where('member_id', $member->id)
            ->first(['balance', 'units']);
        $shareBalance = (string) ($shareAccount->balance ?? '0.00');
        $shareUnits = (int) ($shareAccount->units ?? 0);
        $sharePrice = DB::table('tenants')->where('id', $tenantContext->id())->value('share_price');
        $recentTransactions = DB::table('savings_transactions as transactions')
            ->join('savings_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'transactions.savings_account_id')
                    ->on('accounts.tenant_id', '=', 'transactions.tenant_id');
            })
            ->where('transactions.tenant_id', $tenantContext->id())
            ->where('accounts.member_id', $member->id)
            ->orderByDesc('transactions.business_date')
            ->orderByDesc('transactions.id')
            ->limit(8)
            ->get([
                'transactions.reference',
                'transactions.type',
                'transactions.amount',
                'transactions.currency',
                'transactions.business_date',
                'transactions.reason',
                'accounts.account_no',
            ]);
        $shareRequests = DB::table('share_purchase_requests')
            ->where('tenant_id', $tenantContext->id())
            ->where('member_id', $member->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get(['id', 'units', 'total_amount', 'status', 'created_at']);
        $canViewLoans = PermissionMatrix::can($request->user()->role, 'own.loan.status.view');
        $applications = collect();
        $loans = collect();
        $schedules = collect();
        $loanProducts = collect();
        $loanSummaries = [];
        $loanRepayments = collect();
        if ($canViewLoans) {
            $latestProductVersions = DB::table('loan_product_versions')
                ->select('loan_product_id', DB::raw('MAX(version) as latest_version'))
                ->where('tenant_id', $tenantContext->id())
                ->whereDate('effective_from', '<=', today()->toDateString())
                ->groupBy('loan_product_id');
            if ($member->status === 'active') {
                $loanProducts = DB::table('loan_products as products')
                    ->joinSub($latestProductVersions, 'latest', 'latest.loan_product_id', '=', 'products.id')
                    ->join('loan_product_versions as versions', function ($join): void {
                        $join->on('versions.loan_product_id', '=', 'products.id')
                            ->on('versions.version', '=', 'latest.latest_version')
                            ->on('versions.tenant_id', '=', 'products.tenant_id');
                    })
                    ->where('products.tenant_id', $tenantContext->id())
                    ->where('products.is_active', true)
                    ->where(function ($query): void {
                        $query->whereNull('versions.expected_repayment_date')
                            ->orWhereDate('versions.expected_repayment_date', '>', today()->toDateString());
                    })
                    ->orderBy('products.name')
                    ->get([
                        'versions.id as product_id',
                        'products.name',
                        'versions.description',
                        'versions.min_amount',
                        'versions.max_amount',
                        'versions.annual_rate_percent',
                        'versions.annual_penalty_rate_percent',
                        'versions.interest_method',
                        'versions.max_instalments',
                        'versions.compulsory_guarantors',
                        'versions.requires_crb',
                        'versions.disburse_to_phone',
                        'versions.payment_frequency',
                        'versions.expected_repayment_date',
                    ]);
            }
            $applications = DB::table('loan_applications')
                ->join('loan_product_versions', function ($join): void {
                    $join->on('loan_product_versions.id', '=', 'loan_applications.loan_product_version_id')
                        ->on('loan_product_versions.tenant_id', '=', 'loan_applications.tenant_id');
                })
                ->join('loan_products', function ($join): void {
                    $join->on('loan_products.id', '=', 'loan_product_versions.loan_product_id')
                        ->on('loan_products.tenant_id', '=', 'loan_applications.tenant_id');
                })
                ->where('loan_applications.member_id', $member->id)
                ->where('loan_applications.tenant_id', $tenantContext->id())
                ->orderByDesc('loan_applications.created_at')
                ->get([
                    'loan_products.name as product_name',
                    'loan_applications.amount',
                    'loan_applications.instalments',
                    'loan_applications.status',
                    'loan_applications.created_at',
                    'loan_applications.reason',
                    'loan_applications.requested_due_date',
                    'loan_applications.quoted_total',
                    'loan_applications.quoted_interest',
                    'loan_applications.decision_reason',
                    'loan_product_versions.payment_frequency',
                ]);
            $loans = DB::table('loans')
                ->where('member_id', $member->id)
                ->where('tenant_id', $tenantContext->id())
                ->orderByDesc('disbursed_on')
                ->get(['id', 'loan_no', 'principal', 'principal_outstanding', 'status', 'disbursed_on']);
            $loanSummaries = $loanBalances->summaries($loans, $tenantContext->id());
            $schedules = DB::table('loan_schedules')
                ->whereIn('loan_id', $loans->pluck('id'))
                ->where('tenant_id', $tenantContext->id())
                ->orderBy('due_date')
                ->orderBy('instalment_no')
                ->get()
                ->map(function (object $schedule): object {
                    $due = bcadd((string) $schedule->principal_due, (string) $schedule->interest_due, 2);
                    $paid = bcadd((string) $schedule->principal_paid, (string) $schedule->interest_paid, 2);
                    $schedule->total_due = $due;
                    $schedule->total_paid = $paid;
                    $schedule->remaining = bccomp($paid, $due, 2) >= 0 ? '0.00' : bcsub($due, $paid, 2);

                    return $schedule;
                })
                ->groupBy('loan_id');
            $loanRepayments = DB::table('loan_repayments as repayments')
                ->join('loans', function ($join): void {
                    $join->on('loans.id', '=', 'repayments.loan_id')
                        ->on('loans.tenant_id', '=', 'repayments.tenant_id');
                })
                ->leftJoin('users', function ($join): void {
                    $join->on('users.id', '=', 'repayments.created_by')
                        ->on('users.tenant_id', '=', 'repayments.tenant_id');
                })
                ->where('repayments.tenant_id', $tenantContext->id())
                ->where('loans.member_id', $member->id)
                ->orderByDesc('repayments.business_date')
                ->orderByDesc('repayments.id')
                ->get([
                    'repayments.reference',
                    'repayments.amount',
                    'repayments.business_date',
                    'loans.loan_no',
                    'users.name as received_by',
                ]);
        }

        $withdrawalRequests = DB::table('approval_requests as requests')
            ->join('savings_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'requests.subject_id')
                    ->on('accounts.tenant_id', '=', 'requests.tenant_id');
            })
            ->where('requests.tenant_id', $tenantContext->id())
            ->where('requests.type', 'savings_withdrawal')
            ->where('requests.subject_type', SavingsAccount::class)
            ->where('requests.requested_by', $request->user()->id)
            ->where('accounts.member_id', $member->id)
            ->orderByDesc('requests.created_at')
            ->orderByDesc('requests.id')
            ->limit(20)
            ->get([
                'requests.id',
                'requests.amount',
                'requests.business_date',
                'requests.status',
                'requests.created_at',
                'accounts.account_no',
            ]);

        $supportTickets = DB::table('support_tickets')
            ->where('tenant_id', $tenantContext->id())
            ->where('member_id', $member->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get([
                'id',
                'category',
                'subject',
                'status',
                'priority',
                'response',
                'created_at',
                'updated_at',
            ]);

        $view = $request->routeIs('portal.loans') ? 'portal.loans' : 'portal.index';

        return view($view, compact('member', 'accounts', 'withdrawableAccounts', 'withdrawalRequests', 'supportTickets', 'savingsBalance', 'shareBalance', 'shareUnits', 'sharePrice', 'shareRequests', 'recentTransactions', 'applications', 'loans', 'schedules', 'loanProducts', 'loanSummaries', 'loanRepayments', 'canViewLoans'));
    }

    public function profile(Request $request): View
    {
        $member = $request->user()->member()
            ->where('tenant_id', $request->user()->tenant_id)
            ->firstOrFail();
        $supportTickets = DB::table('support_tickets')
            ->where('tenant_id', $request->user()->tenant_id)
            ->where('member_id', $member->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'category', 'subject', 'status', 'priority', 'response', 'created_at']);
        $email = $request->user()->email;

        return view('portal.profile', compact('member', 'supportTickets', 'email'));
    }

    public function statement(Request $request, SavingsAccount $account): View
    {
        $member = $request->user()->member()
            ->where('tenant_id', $request->user()->tenant_id)
            ->first();
        abort_unless($member && $member->status !== 'closed', 403);

        $account = SavingsAccount::query()
            ->where('member_id', $member->id)
            ->whereKey($account->id)
            ->firstOrFail();
        $transactions = $account->transactions()
            ->orderByDesc('business_date')
            ->orderByDesc('id')
            ->paginate(25);

        return view('portal.statement', compact('member', 'account', 'transactions'));
    }
}
