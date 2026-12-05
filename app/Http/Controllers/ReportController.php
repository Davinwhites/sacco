<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const EXPORTS = ['members', 'savings', 'processing-fees', 'loan-repayments', 'loan-portfolio', 'ledger', 'audit'];

    public function index(Request $request): View
    {
        $data = $this->validatedDates($request);
        $tenantId = (int) $request->user()->tenant_id;
        $ledger = $this->ledgerRows($tenantId, $data);

        $income = '0.00';
        $expenses = '0.00';
        $debits = '0.00';
        $credits = '0.00';
        foreach ($ledger as $row) {
            $debits = bcadd($debits, (string) $row->debits, 2);
            $credits = bcadd($credits, (string) $row->credits, 2);
            if ($row->type === 'income') {
                $income = bcadd($income, bcsub((string) $row->credits, (string) $row->debits, 2), 2);
            } elseif ($row->type === 'expense') {
                $expenses = bcadd($expenses, bcsub((string) $row->debits, (string) $row->credits, 2), 2);
            }
        }

        $savingsBalance = bcadd(
            (string) DB::table('savings_accounts')->where('tenant_id', $tenantId)
                ->where('status', 'active')->sum('balance'),
            '0',
            2,
        );
        $activeMembers = DB::table('members')->where('tenant_id', $tenantId)->where('status', 'active')->count();
        $isBalanced = bccomp($debits, $credits, 2) === 0;

        return view('reports.index', [
            'data' => $data,
            'ledger' => $ledger,
            'income' => $income,
            'expenses' => $expenses,
            'netIncome' => bcsub($income, $expenses, 2),
            'debits' => $debits,
            'credits' => $credits,
            'savingsBalance' => $savingsBalance,
            'activeMembers' => $activeMembers,
            'isBalanced' => $isBalanced,
        ]);
    }

    public function export(Request $request, string $dataset): StreamedResponse
    {
        abort_unless(in_array($dataset, self::EXPORTS, true), 404);
        $data = $this->validatedDates($request);
        $tenantId = (int) $request->user()->tenant_id;
        $filename = sprintf('sacco-%s-%s.csv', $dataset, now()->format('Ymd-His'));

        return response()->streamDownload(function () use ($dataset, $tenantId, $data): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to open CSV download stream.');
            }
            fwrite($output, "\xEF\xBB\xBF");

            foreach ($this->exportRows($dataset, $tenantId, $data) as $row) {
                fputcsv($output, array_map($this->spreadsheetSafe(...), $row), ',', '"', '');
            }
            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @param  array{from?: string, to?: string}  $dates
     * @return Collection<int, object>
     */
    private function ledgerRows(int $tenantId, array $dates): Collection
    {
        return DB::table('chart_of_accounts as accounts')
            ->leftJoin('journal_lines as lines', function ($join): void {
                $join->on('lines.account_id', '=', 'accounts.id')
                    ->on('lines.tenant_id', '=', 'accounts.tenant_id');
            })
            ->leftJoin('journal_entries as entries', function ($join) use ($dates): void {
                $join->on('entries.id', '=', 'lines.journal_entry_id')
                    ->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('entries.business_date', '>=', $from))
                    ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('entries.business_date', '<=', $to));
            })
            ->where('accounts.tenant_id', $tenantId)
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->get([
                'accounts.code',
                'accounts.name',
                'accounts.type',
                DB::raw('COALESCE(SUM(CASE WHEN entries.id IS NOT NULL THEN lines.debit ELSE 0 END), 0) as debits'),
                DB::raw('COALESCE(SUM(CASE WHEN entries.id IS NOT NULL THEN lines.credit ELSE 0 END), 0) as credits'),
            ]);
    }

    /**
     * @param  array{from?: string, to?: string}  $dates
     * @return iterable<array<int, scalar|null>>
     */
    private function exportRows(string $dataset, int $tenantId, array $dates): iterable
    {
        if ($dataset === 'members') {
            yield ['Member number', 'Full name', 'Phone', 'Status', 'Joined'];
            foreach (DB::table('members')->where('tenant_id', $tenantId)->orderBy('member_no')->cursor() as $row) {
                yield [$row->member_no, $row->full_name, $row->phone, $row->status, $row->joined_at];
            }

            return;
        }

        if ($dataset === 'savings') {
            yield ['Transaction date', 'Reference', 'Member number', 'Member name', 'Account number', 'Type', 'Amount', 'Currency', 'Created by'];
            $query = DB::table('savings_transactions as transactions')
                ->join('savings_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'transactions.savings_account_id')
                        ->on('accounts.tenant_id', '=', 'transactions.tenant_id');
                })
                ->join('members', function ($join): void {
                    $join->on('members.id', '=', 'accounts.member_id')
                        ->on('members.tenant_id', '=', 'accounts.tenant_id');
                })
                ->leftJoin('users', function ($join): void {
                    $join->on('users.id', '=', 'transactions.created_by')
                        ->on('users.tenant_id', '=', 'transactions.tenant_id');
                })
                ->where('transactions.tenant_id', $tenantId)
                ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('transactions.business_date', '>=', $from))
                ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('transactions.business_date', '<=', $to))
                ->orderBy('transactions.business_date')->orderBy('transactions.id')
                ->select([
                    'transactions.business_date', 'transactions.reference', 'members.member_no', 'members.full_name',
                    'accounts.account_no', 'transactions.type', 'transactions.amount', 'transactions.currency',
                    'users.name as created_by',
                ]);
            foreach ($query->cursor() as $row) {
                yield array_values((array) $row);
            }

            return;
        }

        if ($dataset === 'ledger') {
            yield ['Date', 'Journal reference', 'Description', 'Account code', 'Account name', 'Account type', 'Debit', 'Credit', 'Created by'];
            $query = DB::table('journal_lines as lines')
                ->join('journal_entries as entries', function ($join): void {
                    $join->on('entries.id', '=', 'lines.journal_entry_id')
                        ->on('entries.tenant_id', '=', 'lines.tenant_id');
                })
                ->join('chart_of_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'lines.account_id')
                        ->on('accounts.tenant_id', '=', 'lines.tenant_id');
                })
                ->leftJoin('users', function ($join): void {
                    $join->on('users.id', '=', 'entries.created_by')
                        ->on('users.tenant_id', '=', 'entries.tenant_id');
                })
                ->where('lines.tenant_id', $tenantId)
                ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('entries.business_date', '>=', $from))
                ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('entries.business_date', '<=', $to))
                ->orderBy('entries.business_date')->orderBy('entries.id')->orderBy('lines.id')
                ->select([
                    'entries.business_date', 'entries.reference', 'entries.description', 'accounts.code',
                    'accounts.name', 'accounts.type', 'lines.debit', 'lines.credit', 'users.name as created_by',
                ]);
            foreach ($query->cursor() as $row) {
                yield array_values((array) $row);
            }

            return;
        }

        if ($dataset === 'processing-fees') {
            yield ['Date', 'Receipt reference', 'Member number', 'Member name', 'Loan reference', 'Amount', 'Currency', 'Collected by'];
            $query = DB::table('processing_fee_receipts as receipts')
                ->join('members', function ($join): void {
                    $join->on('members.id', '=', 'receipts.member_id')
                        ->on('members.tenant_id', '=', 'receipts.tenant_id');
                })
                ->join('users as collectors', function ($join): void {
                    $join->on('collectors.id', '=', 'receipts.collected_by')
                        ->on('collectors.tenant_id', '=', 'receipts.tenant_id');
                })
                ->where('receipts.tenant_id', $tenantId)
                ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('receipts.business_date', '>=', $from))
                ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('receipts.business_date', '<=', $to))
                ->orderBy('receipts.business_date')->orderBy('receipts.id')
                ->select([
                    'receipts.business_date',
                    'receipts.reference',
                    'members.member_no',
                    'members.full_name',
                    'receipts.loan_reference',
                    'receipts.amount',
                    'receipts.currency',
                    'collectors.name as collected_by',
                ]);
            foreach ($query->cursor() as $row) {
                yield array_values((array) $row);
            }

            return;
        }

        if ($dataset === 'loan-repayments') {
            yield ['Payment date', 'Receipt reference', 'Member number', 'Member name', 'Loan number', 'Amount received', 'Interest allocated', 'Principal allocated', 'Currency', 'Recorded by'];
            $allocations = DB::table('repayment_allocations')
                ->where('tenant_id', $tenantId)
                ->select(
                    'loan_repayment_id',
                    DB::raw("SUM(CASE WHEN component = 'interest' THEN amount ELSE 0 END) as interest_paid"),
                    DB::raw("SUM(CASE WHEN component = 'principal' THEN amount ELSE 0 END) as principal_paid"),
                )
                ->groupBy('loan_repayment_id');
            $query = DB::table('loan_repayments as repayments')
                ->join('loans', function ($join): void {
                    $join->on('loans.id', '=', 'repayments.loan_id')
                        ->on('loans.tenant_id', '=', 'repayments.tenant_id');
                })
                ->join('members', function ($join): void {
                    $join->on('members.id', '=', 'loans.member_id')
                        ->on('members.tenant_id', '=', 'loans.tenant_id');
                })
                ->leftJoin('users', function ($join): void {
                    $join->on('users.id', '=', 'repayments.created_by')
                        ->on('users.tenant_id', '=', 'repayments.tenant_id');
                })
                ->leftJoinSub($allocations, 'allocations', 'allocations.loan_repayment_id', '=', 'repayments.id')
                ->where('repayments.tenant_id', $tenantId)
                ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('repayments.business_date', '>=', $from))
                ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('repayments.business_date', '<=', $to))
                ->orderBy('repayments.business_date')->orderBy('repayments.id')
                ->select([
                    'repayments.business_date',
                    'repayments.reference',
                    'members.member_no',
                    'members.full_name',
                    'loans.loan_no',
                    'repayments.amount',
                    'allocations.interest_paid',
                    'allocations.principal_paid',
                    DB::raw('(SELECT currency FROM tenants WHERE tenants.id = repayments.tenant_id) as currency'),
                    'users.name as received_by',
                ]);
            foreach ($query->cursor() as $row) {
                yield array_values((array) $row);
            }

            return;
        }

        if ($dataset === 'loan-portfolio') {
            yield ['Loan number', 'Member number', 'Member name', 'Status', 'Disbursed on', 'Principal issued', 'Total scheduled repayment', 'Total payments recorded', 'Principal remaining', 'Interest remaining', 'Total balance remaining'];
            $scheduleTotals = DB::table('loan_schedules')
                ->where('tenant_id', $tenantId)
                ->select(
                    'loan_id',
                    DB::raw('SUM(principal_due + interest_due) as total_due'),
                    DB::raw('SUM(interest_due - interest_paid) as interest_outstanding'),
                )
                ->groupBy('loan_id');
            $paymentTotals = DB::table('loan_repayments')
                ->where('tenant_id', $tenantId)
                ->select('loan_id', DB::raw('SUM(amount) as total_paid'))
                ->groupBy('loan_id');
            $query = DB::table('loans')
                ->join('members', function ($join): void {
                    $join->on('members.id', '=', 'loans.member_id')
                        ->on('members.tenant_id', '=', 'loans.tenant_id');
                })
                ->leftJoinSub($scheduleTotals, 'schedules', 'schedules.loan_id', '=', 'loans.id')
                ->leftJoinSub($paymentTotals, 'payments', 'payments.loan_id', '=', 'loans.id')
                ->where('loans.tenant_id', $tenantId)
                ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('loans.disbursed_on', '>=', $from))
                ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('loans.disbursed_on', '<=', $to))
                ->orderBy('loans.loan_no')
                ->select([
                    'loans.loan_no',
                    'members.member_no',
                    'members.full_name',
                    'loans.status',
                    'loans.disbursed_on',
                    'loans.principal',
                    DB::raw('COALESCE(schedules.total_due, loans.principal) as total_due'),
                    DB::raw('COALESCE(payments.total_paid, 0) as total_paid'),
                    'loans.principal_outstanding',
                    DB::raw('COALESCE(schedules.interest_outstanding, 0) as interest_outstanding'),
                    DB::raw('loans.principal_outstanding + COALESCE(schedules.interest_outstanding, 0) as outstanding'),
                ]);
            foreach ($query->cursor() as $row) {
                yield array_values((array) $row);
            }

            return;
        }

        yield ['Date/time', 'Action', 'User', 'User email', 'Subject type', 'Subject ID', 'Reference', 'Reason'];
        $query = DB::table('audit_logs')
            ->leftJoin('users', function ($join): void {
                $join->on('users.id', '=', 'audit_logs.user_id')
                    ->on('users.tenant_id', '=', 'audit_logs.tenant_id');
            })
            ->where('audit_logs.tenant_id', $tenantId)
            ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('audit_logs.created_at', '>=', $from))
            ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('audit_logs.created_at', '<=', $to))
            ->orderBy('audit_logs.id')
            ->select([
                'audit_logs.created_at', 'audit_logs.action', 'users.name', 'users.email',
                'audit_logs.subject_type', 'audit_logs.subject_id', 'audit_logs.reference', 'audit_logs.reason',
            ]);
        foreach ($query->cursor() as $row) {
            yield array_values((array) $row);
        }
    }

    /**
     * @return array{from?: string, to?: string}
     */
    private function validatedDates(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
    }

    private function spreadsheetSafe(mixed $value): string
    {
        $value = (string) ($value ?? '');
        if ($value !== '' && preg_match('/^[\s]*[=+\-@]/', $value)) {
            return "'".$value;
        }

        return Str::replace(["\0"], '', $value);
    }
}
