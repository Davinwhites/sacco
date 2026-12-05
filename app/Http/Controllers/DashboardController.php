<?php

namespace App\Http\Controllers;

use App\Domain\Security\PermissionMatrix;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = auth()->user();
        if ($user->role === 'platform_admin') {
            return redirect()->route('platform.tenants.index');
        }
        $tenant = $user->tenant_id
            ? Tenant::query()->whereKey($user->tenant_id)->where('is_active', true)->first()
            : null;
        if (! $tenant) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('home')->withErrors([
                'email' => 'This SACCO account is unavailable. Contact the platform administrator.',
            ]);
        }
        if ($user->role === 'member') {
            return redirect()->route('portal.home');
        }

        $canSeeReports = PermissionMatrix::can($user->role, 'reports.view')
            || PermissionMatrix::can($user->role, 'ledger.view');

        $summary = null;
        $financials = null;
        $todayOps = null;
        $monthlyTrends = null;
        $parData = null;
        $recentTransactions = collect();

        $tid = $user->tenant_id;

        if ($canSeeReports) {
            // ── Core counts ──
            $summary = [
                'members'        => DB::table('members')->where('tenant_id', $tid)->where('status', 'active')->count(),
                'savings_accounts' => DB::table('savings_accounts')->where('tenant_id', $tid)->where('status', 'active')->count(),
                'active_loans'   => DB::table('loans')->where('tenant_id', $tid)->where('status', 'active')->count(),
                'pending_approvals' => DB::table('approval_requests')->where('tenant_id', $tid)->where('status', 'pending')->count(),
                'pending_loan_applications' => DB::table('loan_applications')->where('tenant_id', $tid)->where('status', 'pending_approval')->count(),
            ];

            // ── Financial totals ──
            $totalSavings = DB::table('savings_accounts')->where('tenant_id', $tid)->where('status', 'active')->sum('balance');
            $totalLoanOutstanding = DB::table('loans')->where('tenant_id', $tid)->where('status', 'active')->sum('principal_outstanding');
            $totalLoanDisbursed = DB::table('loans')->where('tenant_id', $tid)->where('status', 'active')->sum('principal');
            $totalShares = DB::table('share_accounts')
                ->join('members', 'members.id', '=', 'share_accounts.member_id')
                ->where('members.tenant_id', $tid)->sum('share_accounts.balance');
            $totalShareUnits = DB::table('share_accounts')
                ->join('members', 'members.id', '=', 'share_accounts.member_id')
                ->where('members.tenant_id', $tid)->sum('share_accounts.units');

            $financials = [
                'total_savings'          => $totalSavings,
                'total_loan_outstanding' => $totalLoanOutstanding,
                'total_loan_disbursed'   => $totalLoanDisbursed,
                'total_shares_value'     => $totalShares,
                'total_share_units'      => $totalShareUnits,
            ];

            // ── Portfolio at Risk (PAR) ──
            $today = Carbon::today();
            $overdueSchedules = DB::table('loan_schedules')
                ->join('loans', 'loans.id', '=', 'loan_schedules.loan_id')
                ->where('loans.tenant_id', $tid)
                ->where('loans.status', 'active')
                ->where('loan_schedules.due_date', '<', $today)
                ->whereColumn('loan_schedules.principal_paid', '<', 'loan_schedules.principal_due')
                ->select(
                    'loan_schedules.due_date',
                    DB::raw('(loan_schedules.principal_due - loan_schedules.principal_paid) as arrears_amount'),
                    'loans.id as loan_id'
                )
                ->get();

            $parBuckets = ['1_30' => 0, '31_60' => 0, '61_90' => 0, '90_plus' => 0];
            $totalArrears = 0;
            $loansInArrears = collect();
            foreach ($overdueSchedules as $row) {
                $daysOverdue = $today->diffInDays(Carbon::parse($row->due_date));
                $totalArrears += $row->arrears_amount;
                $loansInArrears->push($row->loan_id);
                if ($daysOverdue <= 30) {
                    $parBuckets['1_30'] += $row->arrears_amount;
                } elseif ($daysOverdue <= 60) {
                    $parBuckets['31_60'] += $row->arrears_amount;
                } elseif ($daysOverdue <= 90) {
                    $parBuckets['61_90'] += $row->arrears_amount;
                } else {
                    $parBuckets['90_plus'] += $row->arrears_amount;
                }
            }

            $parPercent = $totalLoanOutstanding > 0
                ? round(($totalArrears / $totalLoanOutstanding) * 100, 2)
                : 0;

            $parData = [
                'total_arrears'     => $totalArrears,
                'par_percent'       => $parPercent,
                'clients_in_arrears' => $loansInArrears->unique()->count(),
                'buckets'           => $parBuckets,
            ];

            // ── Today's operations ──
            $todayDeposits = DB::table('savings_transactions')
                ->join('savings_accounts', 'savings_accounts.id', '=', 'savings_transactions.savings_account_id')
                ->where('savings_accounts.tenant_id', $tid)
                ->where('savings_transactions.type', 'deposit')
                ->whereNull('savings_transactions.reversal_of_id')
                ->whereDate('savings_transactions.created_at', $today)
                ->sum('savings_transactions.amount');

            $todayWithdrawals = DB::table('savings_transactions')
                ->join('savings_accounts', 'savings_accounts.id', '=', 'savings_transactions.savings_account_id')
                ->where('savings_accounts.tenant_id', $tid)
                ->where('savings_transactions.type', 'withdrawal')
                ->whereNull('savings_transactions.reversal_of_id')
                ->whereDate('savings_transactions.created_at', $today)
                ->sum('savings_transactions.amount');

            $todayRepayments = DB::table('loan_repayments')
                ->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
                ->where('loans.tenant_id', $tid)
                ->whereNull('loan_repayments.reversal_of_id')
                ->whereDate('loan_repayments.created_at', $today)
                ->sum('loan_repayments.amount');

            $todayOps = [
                'deposits'    => $todayDeposits,
                'withdrawals' => $todayWithdrawals,
                'repayments'  => $todayRepayments,
                'net_inflow'  => $todayDeposits + $todayRepayments - $todayWithdrawals,
            ];

            // ── Monthly savings trend (last 6 months) ──
            $sixMonthsAgo = $today->copy()->subMonths(5)->startOfMonth();
            $monthlyDeposits = DB::table('savings_transactions')
                ->join('savings_accounts', 'savings_accounts.id', '=', 'savings_transactions.savings_account_id')
                ->where('savings_accounts.tenant_id', $tid)
                ->where('savings_transactions.type', 'deposit')
                ->whereNull('savings_transactions.reversal_of_id')
                ->where('savings_transactions.created_at', '>=', $sixMonthsAgo)
                ->select(
                    DB::raw("strftime('%Y-%m', savings_transactions.created_at) as month"),
                    DB::raw('SUM(savings_transactions.amount) as total')
                )
                ->groupBy('month')
                ->orderBy('month')
                ->pluck('total', 'month');

            $monthlyWithdrawals = DB::table('savings_transactions')
                ->join('savings_accounts', 'savings_accounts.id', '=', 'savings_transactions.savings_account_id')
                ->where('savings_accounts.tenant_id', $tid)
                ->where('savings_transactions.type', 'withdrawal')
                ->whereNull('savings_transactions.reversal_of_id')
                ->where('savings_transactions.created_at', '>=', $sixMonthsAgo)
                ->select(
                    DB::raw("strftime('%Y-%m', savings_transactions.created_at) as month"),
                    DB::raw('SUM(savings_transactions.amount) as total')
                )
                ->groupBy('month')
                ->orderBy('month')
                ->pluck('total', 'month');

            // Build 6-month labels
            $monthLabels = [];
            $depositSeries = [];
            $withdrawalSeries = [];
            for ($i = 5; $i >= 0; $i--) {
                $m = $today->copy()->subMonths($i);
                $key = $m->format('Y-m');
                $monthLabels[] = $m->format('M Y');
                $depositSeries[] = (float) ($monthlyDeposits[$key] ?? 0);
                $withdrawalSeries[] = (float) ($monthlyWithdrawals[$key] ?? 0);
            }

            $monthlyTrends = [
                'labels'      => $monthLabels,
                'deposits'    => $depositSeries,
                'withdrawals' => $withdrawalSeries,
            ];

            // ── New members this month ──
            $newMembersThisMonth = DB::table('members')
                ->where('tenant_id', $tid)
                ->where('joined_at', '>=', $today->copy()->startOfMonth())
                ->count();

            // ── Loans disbursed this month ──
            $loansDisbursedThisMonth = DB::table('loans')
                ->where('tenant_id', $tid)
                ->where('disbursed_on', '>=', $today->copy()->startOfMonth())
                ->count();
            $loansDisbursedAmountThisMonth = DB::table('loans')
                ->where('tenant_id', $tid)
                ->where('disbursed_on', '>=', $today->copy()->startOfMonth())
                ->sum('principal');

            // ── Repayments collected this month ──
            $repaymentsThisMonth = DB::table('loan_repayments')
                ->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
                ->where('loans.tenant_id', $tid)
                ->whereNull('loan_repayments.reversal_of_id')
                ->where('loan_repayments.created_at', '>=', $today->copy()->startOfMonth())
                ->sum('loan_repayments.amount');

            // ── Upcoming repayments due (next 7 days) ──
            $upcomingRepayments = DB::table('loan_schedules')
                ->join('loans', 'loans.id', '=', 'loan_schedules.loan_id')
                ->join('members', 'members.id', '=', 'loans.member_id')
                ->where('loans.tenant_id', $tid)
                ->where('loans.status', 'active')
                ->whereBetween('loan_schedules.due_date', [$today, $today->copy()->addDays(7)])
                ->whereColumn('loan_schedules.principal_paid', '<', 'loan_schedules.principal_due')
                ->orderBy('loan_schedules.due_date')
                ->limit(10)
                ->get([
                    'loans.loan_no',
                    'members.full_name as member_name',
                    'members.member_no',
                    'loan_schedules.due_date',
                    'loan_schedules.instalment_no',
                    DB::raw('(loan_schedules.principal_due - loan_schedules.principal_paid + loan_schedules.interest_due - loan_schedules.interest_paid) as amount_due'),
                ]);

            // ── Expenses this month ──
            $expensesThisMonth = DB::table('operating_expenses')
                ->where('tenant_id', $tid)
                ->where('business_date', '>=', $today->copy()->startOfMonth())
                ->sum('amount');

            // ── Recent loan repayments ──
            $recentRepayments = DB::table('loan_repayments as r')
                ->join('loans as l', 'l.id', '=', 'r.loan_id')
                ->join('members as m', 'm.id', '=', 'l.member_id')
                ->where('l.tenant_id', $tid)
                ->whereNull('r.reversal_of_id')
                ->orderByDesc('r.created_at')
                ->limit(6)
                ->get([
                    'r.reference',
                    'r.created_at',
                    'm.full_name as member_name',
                    'm.member_no',
                    'l.loan_no',
                    'r.amount',
                ]);

            // ── Recent transactions (savings) ──
            $recentTransactions = DB::table('savings_transactions as t')
                ->join('savings_accounts as sa', 'sa.id', '=', 't.savings_account_id')
                ->join('members as m', 'm.id', '=', 'sa.member_id')
                ->where('sa.tenant_id', $tid)
                ->whereNull('t.reversal_of_id')
                ->orderByDesc('t.created_at')
                ->limit(8)
                ->get([
                    't.reference',
                    't.created_at',
                    'm.full_name as member_name',
                    'm.member_no',
                    't.type',
                    't.amount',
                    't.currency',
                    'sa.balance as balance_after',
                ]);
        }

        return view('dashboard', [
            'summary'            => $summary,
            'financials'         => $financials,
            'todayOps'           => $todayOps,
            'monthlyTrends'      => $monthlyTrends,
            'parData'            => $parData,
            'recentTransactions' => $recentTransactions,
            'newMembersThisMonth'          => $newMembersThisMonth ?? 0,
            'loansDisbursedThisMonth'      => $loansDisbursedThisMonth ?? 0,
            'loansDisbursedAmountThisMonth' => $loansDisbursedAmountThisMonth ?? 0,
            'repaymentsThisMonth'          => $repaymentsThisMonth ?? 0,
            'upcomingRepayments'           => $upcomingRepayments ?? collect(),
            'expensesThisMonth'            => $expensesThisMonth ?? 0,
            'recentRepayments'             => $recentRepayments ?? collect(),
            'asOf'               => now(),
            'currency'           => $tenant->currency ?? 'UGX',
        ]);
    }
}
