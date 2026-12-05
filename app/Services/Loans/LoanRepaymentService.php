<?php

namespace App\Services\Loans;

use App\Services\Accounting\JournalService;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoanRepaymentService
{
    public function __construct(
        private TenantContext $tenantContext,
        private JournalService $journals,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{id:int,reference:string,outstanding:string,duplicate:bool}
     */
    public function post(
        int $loanId,
        string $amount,
        string $businessDate,
        string $reference,
        string $idempotencyKey,
        int $userId,
    ): array {
        return DB::transaction(function () use ($loanId, $amount, $businessDate, $reference, $idempotencyKey, $userId): array {
            $tenantId = $this->tenantContext->id();
            $loan = DB::table('loans')
                ->where('tenant_id', $tenantId)
                ->where('id', $loanId)
                ->lockForUpdate()
                ->first();
            abort_unless($loan, 404);

            $existing = DB::table('loan_repayments')
                ->where('tenant_id', $tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                if ((int) $existing->loan_id !== $loanId
                    || bccomp((string) $existing->amount, $amount, 2) !== 0
                    || $existing->business_date !== $businessDate
                    || $existing->reference !== $reference) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This payment form was already used with different details. Refresh the page before posting another payment.']);
                }

                return [
                    'id' => (int) $existing->id,
                    'reference' => $existing->reference,
                    'outstanding' => $this->outstanding($loan, $tenantId),
                    'duplicate' => true,
                ];
            }

            if ($loan->status !== 'active') {
                throw ValidationException::withMessages(['loan' => 'Payments can only be posted to active loans.']);
            }
            if (DB::table('loan_repayments')->where('tenant_id', $tenantId)->where('reference', $reference)->exists()) {
                throw ValidationException::withMessages(['reference' => 'This receipt/reference has already been recorded.']);
            }

            $schedules = DB::table('loan_schedules')
                ->where('tenant_id', $tenantId)
                ->where('loan_id', $loanId)
                ->orderBy('due_date')
                ->orderBy('instalment_no')
                ->lockForUpdate()
                ->get();
            if ($schedules->isEmpty()) {
                throw ValidationException::withMessages(['loan' => 'This loan has no repayment schedule, so the payment cannot be allocated safely. Contact an administrator.']);
            }

            $scheduledPrincipalRemaining = '0.00';
            $interestRemaining = '0.00';
            foreach ($schedules as $schedule) {
                $principal = bcsub((string) $schedule->principal_due, (string) $schedule->principal_paid, 2);
                $interest = bcsub((string) $schedule->interest_due, (string) $schedule->interest_paid, 2);
                if (bccomp($principal, '0', 2) < 0 || bccomp($interest, '0', 2) < 0) {
                    throw ValidationException::withMessages(['loan' => 'The loan schedule contains invalid paid totals. Contact an administrator.']);
                }
                $scheduledPrincipalRemaining = bcadd($scheduledPrincipalRemaining, $principal, 2);
                $interestRemaining = bcadd($interestRemaining, $interest, 2);
            }
            $principalOutstanding = bcadd((string) $loan->principal_outstanding, '0', 2);
            if (bccomp($scheduledPrincipalRemaining, $principalOutstanding, 2) !== 0) {
                throw ValidationException::withMessages(['loan' => 'The loan schedule does not match its outstanding principal. Resolve the discrepancy before recording a payment.']);
            }
            $outstandingBefore = bcadd($principalOutstanding, $interestRemaining, 2);
            if (bccomp($amount, $outstandingBefore, 2) > 0) {
                throw ValidationException::withMessages(['amount' => "Payment cannot exceed the remaining loan balance of {$outstandingBefore}."]);
            }

            $interestPaid = '0.00';
            $principalPaid = '0.00';
            $allocations = [];
            $remaining = $amount;
            foreach ($schedules as $schedule) {
                $available = bcsub((string) $schedule->interest_due, (string) $schedule->interest_paid, 2);
                $part = $this->take($remaining, $available);
                if (bccomp($part, '0', 2) > 0) {
                    $allocations[] = ['schedule' => $schedule, 'component' => 'interest', 'amount' => $part];
                    $interestPaid = bcadd($interestPaid, $part, 2);
                    $remaining = bcsub($remaining, $part, 2);
                }
                if (bccomp($remaining, '0', 2) === 0) {
                    break;
                }
            }
            foreach ($schedules as $schedule) {
                $available = bcsub((string) $schedule->principal_due, (string) $schedule->principal_paid, 2);
                $part = $this->take($remaining, $available);
                if (bccomp($part, '0', 2) > 0) {
                    $allocations[] = ['schedule' => $schedule, 'component' => 'principal', 'amount' => $part];
                    $principalPaid = bcadd($principalPaid, $part, 2);
                    $remaining = bcsub($remaining, $part, 2);
                }
                if (bccomp($remaining, '0', 2) === 0) {
                    break;
                }
            }
            if (bccomp($remaining, '0', 2) !== 0) {
                throw ValidationException::withMessages(['amount' => 'The payment could not be allocated to the loan schedule. Contact an administrator.']);
            }

            $tenant = DB::table('tenants')->where('id', $tenantId)->firstOrFail();
            $this->validateAccounts($tenant, $principalPaid, $interestPaid);
            $closedPeriod = DB::table('fiscal_periods')
                ->where('tenant_id', $tenantId)
                ->where('status', 'closed')
                ->where('starts_on', '<=', $businessDate)
                ->where('ends_on', '>=', $businessDate)
                ->exists();
            if ($closedPeriod) {
                throw ValidationException::withMessages(['business_date' => 'The selected date falls in a closed accounting period.']);
            }

            $lines = [['account_code' => $tenant->cash_account_code, 'debit' => $amount]];
            if (bccomp($principalPaid, '0', 2) > 0) {
                $lines[] = ['account_code' => $tenant->loan_receivable_account_code, 'credit' => $principalPaid];
            }
            if (bccomp($interestPaid, '0', 2) > 0) {
                $lines[] = ['account_code' => $tenant->interest_income_account_code, 'credit' => $interestPaid];
            }
            $journalId = $this->journals->post(
                'JRN-'.Str::upper(Str::random(16)),
                $businessDate,
                "Loan repayment {$reference} for {$loan->loan_no}",
                $lines,
                $userId,
            );

            $repaymentId = DB::table('loan_repayments')->insertGetId([
                'tenant_id' => $tenantId,
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'loan_id' => $loanId,
                'amount' => $amount,
                'business_date' => $businessDate,
                'journal_entry_id' => $journalId,
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($allocations as $allocation) {
                $schedule = $allocation['schedule'];
                $column = $allocation['component'] === 'interest' ? 'interest_paid' : 'principal_paid';
                DB::table('loan_schedules')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $schedule->id)
                    ->increment($column, $allocation['amount']);
                DB::table('repayment_allocations')->insert([
                    'tenant_id' => $tenantId,
                    'loan_repayment_id' => $repaymentId,
                    'component' => $allocation['component'],
                    'amount' => $allocation['amount'],
                ]);
            }

            $principalAfter = bcsub($principalOutstanding, $principalPaid, 2);
            $interestAfter = bcsub($interestRemaining, $interestPaid, 2);
            $outstandingAfter = bcadd($principalAfter, $interestAfter, 2);
            DB::table('loans')
                ->where('tenant_id', $tenantId)
                ->where('id', $loanId)
                ->update([
                    'principal_outstanding' => $principalAfter,
                    'status' => bccomp($outstandingAfter, '0', 2) === 0 ? 'settled' : 'active',
                    'updated_at' => now(),
                ]);

            $this->audit->log(
                'loan.repayment.posted',
                $userId,
                'loan_repayment',
                $repaymentId,
                $reference,
                after: [
                    'loan_no' => $loan->loan_no,
                    'amount' => $amount,
                    'interest_paid' => $interestPaid,
                    'principal_paid' => $principalPaid,
                    'outstanding_before' => $outstandingBefore,
                    'outstanding_after' => $outstandingAfter,
                ],
                tenantId: $tenantId,
            );

            return [
                'id' => $repaymentId,
                'reference' => $reference,
                'outstanding' => $outstandingAfter,
                'duplicate' => false,
            ];
        });
    }

    private function take(string $remaining, string $available): string
    {
        if (bccomp($available, '0', 2) <= 0 || bccomp($remaining, '0', 2) <= 0) {
            return '0.00';
        }

        return bccomp($remaining, $available, 2) < 0 ? $remaining : $available;
    }

    private function outstanding(object $loan, int $tenantId): string
    {
        $interest = DB::table('loan_schedules')
            ->where('tenant_id', $tenantId)
            ->where('loan_id', $loan->id)
            ->selectRaw('COALESCE(SUM(interest_due - interest_paid), 0) as outstanding')
            ->value('outstanding');

        return bcadd((string) $loan->principal_outstanding, (string) $interest, 2);
    }

    private function validateAccounts(object $tenant, string $principalPaid, string $interestPaid): void
    {
        $required = [
            $tenant->cash_account_code => 'asset',
        ];
        if (bccomp($principalPaid, '0', 2) > 0) {
            $required[$tenant->loan_receivable_account_code] = 'asset';
        }
        if (bccomp($interestPaid, '0', 2) > 0) {
            $required[$tenant->interest_income_account_code] = 'income';
        }

        foreach ($required as $code => $type) {
            $account = DB::table('chart_of_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('code', $code)
                ->where('is_active', true)
                ->first();
            if (! $account || $account->type !== $type) {
                throw ValidationException::withMessages([
                    'loan' => "Configure an active {$type} account for code {$code} before posting loan repayments.",
                ]);
            }
        }
    }
}
