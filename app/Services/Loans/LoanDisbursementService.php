<?php

namespace App\Services\Loans;

use App\Services\Accounting\JournalService;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoanDisbursementService
{
    public function __construct(
        private TenantContext $tenantContext,
        private JournalService $journals,
    ) {}

    public function disburse(object $application, int $userId, ?string $disbursedOn = null): array
    {
        $tenantId = $this->tenantContext->id();
        $tenant = DB::table('tenants')->where('id', $tenantId)->firstOrFail();
        $this->validateAccounts($tenant);

        if (! $application->quote_schedule || ! $application->quoted_total || ! $application->quoted_interest) {
            throw ValidationException::withMessages([
                'decision' => 'This application has no complete repayment quote. It cannot be approved and disbursed.',
            ]);
        }

        try {
            $schedule = json_decode($application->quote_schedule, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages([
                'decision' => 'The repayment schedule is invalid. Recalculate the loan quote before approving it.',
            ]);
        }

        if (! is_array($schedule) || count($schedule) !== (int) $application->instalments) {
            throw ValidationException::withMessages([
                'decision' => 'The repayment schedule does not match the requested instalment count.',
            ]);
        }

        $principalTotal = '0.00';
        $interestTotal = '0.00';
        $rows = [];
        foreach ($schedule as $index => $row) {
            $dueDate = is_array($row) && isset($row['due_date']) && is_string($row['due_date'])
                ? CarbonImmutable::createFromFormat('!Y-m-d', $row['due_date'])
                : false;
            if (! is_array($row)
                || ! isset($row['no'], $row['due_date'], $row['principal'], $row['interest'], $row['total'])
                || (int) $row['no'] !== $index + 1
                || ! is_string($row['due_date'])
                || ! $dueDate
                || $dueDate->format('Y-m-d') !== $row['due_date']
                || ! $this->validAmount($row['principal'])
                || ! $this->validAmount($row['interest'])
                || ! $this->validAmount($row['total'])
                || bccomp($row['principal'], '0', 2) < 0
                || bccomp($row['interest'], '0', 2) < 0
                || bccomp($row['total'], bcadd($row['principal'], $row['interest'], 2), 2) !== 0) {
                throw ValidationException::withMessages([
                    'decision' => 'The repayment schedule contains invalid entries. Recalculate the quote before approving it.',
                ]);
            }
            $principalTotal = bcadd($principalTotal, $row['principal'], 2);
            $interestTotal = bcadd($interestTotal, $row['interest'], 2);
            $rows[] = $row;
        }

        if (bccomp($principalTotal, (string) $application->amount, 2) !== 0
            || bccomp($interestTotal, (string) $application->quoted_interest, 2) !== 0
            || bccomp(bcadd($principalTotal, $interestTotal, 2), (string) $application->quoted_total, 2) !== 0) {
            throw ValidationException::withMessages([
                'decision' => 'The repayment schedule does not match the approved amount and quote totals.',
            ]);
        }

        $loanNo = 'LN-'.strtoupper(substr(hash('sha256', "{$tenantId}:{$application->id}"), 0, 24));
        if (DB::table('loans')->where('tenant_id', $tenantId)->where('loan_no', $loanNo)->exists()) {
            throw ValidationException::withMessages([
                'decision' => 'A loan record already exists for this application. Contact an administrator.',
            ]);
        }

        $disbursedOn ??= today()->toDateString();
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $disbursedOn);
        if (! $date || $date->format('Y-m-d') !== $disbursedOn || $date->isAfter(today())) {
            throw ValidationException::withMessages([
                'disbursed_on' => 'Choose a valid disbursement date that is not in the future.',
            ]);
        }
        if (DB::table('fiscal_periods')
            ->where('tenant_id', $tenantId)
            ->where('status', 'closed')
            ->where('starts_on', '<=', $disbursedOn)
            ->where('ends_on', '>=', $disbursedOn)
            ->exists()) {
            throw ValidationException::withMessages([
                'decision' => 'The current accounting period is closed. The loan cannot be disbursed.',
            ]);
        }

        $journalId = $this->journals->post(
            'JRN-'.Str::upper(Str::random(16)),
            $disbursedOn,
            "Loan disbursement {$loanNo} to application {$application->id}",
            [
                ['account_code' => $tenant->loan_receivable_account_code, 'debit' => (string) $application->amount],
                ['account_code' => $tenant->cash_account_code, 'credit' => (string) $application->amount],
            ],
            $userId,
        );

        $loanId = DB::table('loans')->insertGetId([
            'tenant_id' => $tenantId,
            'loan_no' => $loanNo,
            'loan_application_id' => $application->id,
            'member_id' => $application->member_id,
            'principal' => $application->amount,
            'principal_outstanding' => $application->amount,
            'status' => 'active',
            'disbursement_journal_id' => $journalId,
            'disbursed_on' => $disbursedOn,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($rows as $row) {
            DB::table('loan_schedules')->insert([
                'tenant_id' => $tenantId,
                'loan_id' => $loanId,
                'instalment_no' => $row['no'],
                'due_date' => $row['due_date'],
                'principal_due' => $row['principal'],
                'interest_due' => $row['interest'],
                'principal_paid' => '0.00',
                'interest_paid' => '0.00',
            ]);
        }

        return [
            'loan_id' => $loanId,
            'loan_no' => $loanNo,
            'disbursed_on' => $disbursedOn,
        ];
    }

    private function validateAccounts(object $tenant): void
    {
        foreach ([
            $tenant->loan_receivable_account_code => 'asset',
            $tenant->cash_account_code => 'asset',
        ] as $code => $type) {
            $account = DB::table('chart_of_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('code', $code)
                ->where('is_active', true)
                ->first();
            if (! $account || $account->type !== $type) {
                throw ValidationException::withMessages([
                    'decision' => "Configure an active {$type} account for code {$code} before approving and disbursing loans.",
                ]);
            }
        }
    }

    private function validAmount(mixed $amount): bool
    {
        return is_string($amount) && preg_match('/^\d+(\.\d{1,2})?$/', $amount) === 1;
    }
}
