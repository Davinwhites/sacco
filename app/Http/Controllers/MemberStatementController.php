<?php

namespace App\Http\Controllers;

use App\Domain\Security\PermissionMatrix;
use App\Models\Member;
use App\Services\Loans\LoanBalanceService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class MemberStatementController extends Controller
{
    public function own(Request $request, TenantContext $tenantContext): View
    {
        $member = Member::query()
            ->where('tenant_id', $tenantContext->id())
            ->whereKey($request->user()->member_id)
            ->firstOrFail();

        return $this->statement($request, $member, $tenantContext);
    }

    public function show(Request $request, Member $member, TenantContext $tenantContext): View
    {
        return $this->statement($request, $member, $tenantContext);
    }

    public function downloadOwn(Request $request, TenantContext $tenantContext): Response
    {
        $member = Member::query()
            ->where('tenant_id', $tenantContext->id())
            ->whereKey($request->user()->member_id)
            ->firstOrFail();

        return $this->download($request, $member, $tenantContext);
    }

    public function download(Request $request, Member $member, TenantContext $tenantContext): Response
    {
        abort_unless(PermissionMatrix::can($request->user()->role, 'members.view')
            || ((int) $request->user()->member_id === (int) $member->id
                && PermissionMatrix::can($request->user()->role, 'own.statement.view')), 403);

        $statement = $this->data($request, $member, $tenantContext);
        $html = view('statements.print', $statement)->render();
        $filename = 'member-statement-'.$member->member_no.'-'.$statement['dates']['from'].'-to-'.$statement['dates']['to'].'.html';

        return response()->streamDownload(
            static function () use ($html): void {
                echo $html;
            },
            $filename,
            ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'private, no-store'],
        );
    }

    private function statement(Request $request, Member $member, TenantContext $tenantContext): View
    {
        abort_unless(PermissionMatrix::can($request->user()->role, 'members.view')
            || ((int) $request->user()->member_id === (int) $member->id
                && PermissionMatrix::can($request->user()->role, 'own.statement.view')), 403);

        return view('statements.show', $this->data($request, $member, $tenantContext));
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Request $request, Member $member, TenantContext $tenantContext): array
    {
        abort_unless((int) $member->tenant_id === $tenantContext->id(), 404);
        $period = $request->validate([
            'period' => ['nullable', 'in:week,month,year,custom'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $periodName = $period['period'] ?? 'month';
        $today = Carbon::today();
        if ($periodName === 'custom') {
            if (empty($period['from']) || empty($period['to'])) {
                throw ValidationException::withMessages(['from' => 'Choose both the start and end dates for a custom statement.']);
            }
            $from = Carbon::parse($period['from'])->startOfDay();
            $to = Carbon::parse($period['to'])->endOfDay();
        } else {
            $from = match ($periodName) {
                'week' => $today->copy()->startOfWeek(),
                'year' => $today->copy()->startOfYear(),
                default => $today->copy()->startOfMonth(),
            };
            $to = $today->copy()->endOfDay();
        }

        $tenantId = $tenantContext->id();
        $transactions = DB::table('savings_transactions as transactions')
            ->join('savings_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'transactions.savings_account_id')
                    ->on('accounts.tenant_id', '=', 'transactions.tenant_id');
            })
            ->where('transactions.tenant_id', $tenantId)
            ->where('accounts.member_id', $member->id)
            ->whereDate('transactions.business_date', '>=', $from->toDateString())
            ->whereDate('transactions.business_date', '<=', $to->toDateString())
            ->orderBy('transactions.business_date')
            ->orderBy('transactions.id')
            ->get(['transactions.business_date', 'transactions.reference', 'transactions.type', 'transactions.amount', 'transactions.reason', 'accounts.account_no'])
            ->map(fn (object $row): array => [
                'date' => $row->business_date,
                'type' => $row->type === 'deposit' ? 'Savings deposit' : 'Savings withdrawal',
                'reference' => $row->reference,
                'description' => 'Savings account '.$row->account_no.($row->reason ? ' · '.$row->reason : ''),
                'amount' => $row->amount,
                'direction' => $row->type === 'deposit' ? 'In' : 'Out',
                'category' => 'savings',
            ]);

        $disbursements = DB::table('loans')
            ->where('tenant_id', $tenantId)
            ->where('member_id', $member->id)
            ->whereBetween('disbursed_on', [$from->toDateString(), $to->toDateString()])
            ->orderBy('disbursed_on')
            ->get(['loan_no', 'principal', 'disbursed_on'])
            ->map(fn (object $row): array => [
                'date' => $row->disbursed_on,
                'type' => 'Loan disbursed',
                'reference' => $row->loan_no,
                'description' => 'Loan principal issued',
                'amount' => $row->principal,
                'direction' => 'Loan',
                'category' => 'loan',
            ]);

        $allocationTotals = DB::table('repayment_allocations')
            ->where('tenant_id', $tenantId)
            ->select(
                'loan_repayment_id',
                DB::raw("SUM(CASE WHEN component = 'interest' THEN amount ELSE 0 END) as interest_paid"),
                DB::raw("SUM(CASE WHEN component = 'principal' THEN amount ELSE 0 END) as principal_paid"),
            )
            ->groupBy('loan_repayment_id');
        $repayments = DB::table('loan_repayments as repayments')
            ->join('loans', function ($join): void {
                $join->on('loans.id', '=', 'repayments.loan_id')
                    ->on('loans.tenant_id', '=', 'repayments.tenant_id');
            })
            ->leftJoin('users', function ($join): void {
                $join->on('users.id', '=', 'repayments.created_by')
                    ->on('users.tenant_id', '=', 'repayments.tenant_id');
            })
            ->leftJoinSub($allocationTotals, 'allocations', 'allocations.loan_repayment_id', '=', 'repayments.id')
            ->where('repayments.tenant_id', $tenantId)
            ->where('loans.member_id', $member->id)
            ->whereBetween('repayments.business_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('repayments.business_date')
            ->get([
                'repayments.business_date',
                'repayments.reference',
                'repayments.amount',
                'loans.loan_no',
                'users.name as received_by',
                'allocations.interest_paid',
                'allocations.principal_paid',
            ])
            ->map(fn (object $row): array => [
                'date' => $row->business_date,
                'type' => 'Loan repayment',
                'reference' => $row->reference,
                'description' => 'Payment for loan '.$row->loan_no
                    .' · interest '.($row->interest_paid ?? '0.00')
                    .' · principal '.($row->principal_paid ?? '0.00')
                    .' · received by '.($row->received_by ?: 'Unavailable'),
                'amount' => $row->amount,
                'direction' => 'Paid',
                'category' => 'loan',
            ]);

        $entries = $transactions->concat($disbursements)->concat($repayments)
            ->sortBy([['date', 'asc'], ['reference', 'asc']])->values();
        $openingBalance = DB::table('savings_transactions as transactions')
            ->join('savings_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'transactions.savings_account_id')
                    ->on('accounts.tenant_id', '=', 'transactions.tenant_id');
            })
            ->where('transactions.tenant_id', $tenantId)
            ->where('accounts.member_id', $member->id)
            ->whereDate('transactions.business_date', '<', $from->toDateString())
            ->selectRaw("COALESCE(SUM(CASE WHEN transactions.type = 'deposit' THEN transactions.amount ELSE -transactions.amount END), 0) as balance")
            ->value('balance');
        $closingBalance = (string) $openingBalance;
        foreach ($entries->where('category', 'savings') as $entry) {
            $closingBalance = $entry['direction'] === 'In'
                ? bcadd($closingBalance, (string) $entry['amount'], 2)
                : bcsub($closingBalance, (string) $entry['amount'], 2);
        }
        $photoData = null;
        $memberLoans = DB::table('loans')
            ->where('tenant_id', $tenantId)
            ->where('member_id', $member->id)
            ->orderBy('loan_no')
            ->get(['id', 'loan_no', 'principal', 'principal_outstanding', 'status', 'disbursed_on']);
        $loanSummaries = app(LoanBalanceService::class)->summaries($memberLoans, $tenantId);
        $loanTotals = ['total_due' => '0.00', 'total_paid' => '0.00', 'outstanding' => '0.00'];
        foreach ($loanSummaries as $summary) {
            foreach (array_keys($loanTotals) as $key) {
                $loanTotals[$key] = bcadd($loanTotals[$key], $summary[$key], 2);
            }
        }
        $isMemberView = (int) $request->user()->member_id === (int) $member->id;
        $canViewIdentity = PermissionMatrix::can($request->user()->role, 'members.identity.view') || $isMemberView;
        if ($canViewIdentity && $member->photo_path && Storage::disk()->exists($member->photo_path)) {
            $photoData = 'data:'.Storage::disk()->mimeType($member->photo_path).';base64,'.base64_encode(Storage::disk()->get($member->photo_path));
        }

        return [
            'member' => $member,
            'entries' => $entries,
            'memberLoans' => $memberLoans,
            'loanSummaries' => $loanSummaries,
            'loanTotals' => $loanTotals,
            'openingBalance' => bcadd((string) $openingBalance, '0', 2),
            'closingBalance' => bcadd($closingBalance, '0', 2),
            'dates' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'period' => $periodName],
            'photoData' => $photoData,
            'activeTenant' => DB::table('tenants')->where('id', $tenantId)->first(),
            'isMemberView' => $isMemberView,
            'canViewIdentity' => $canViewIdentity,
        ];
    }
}
