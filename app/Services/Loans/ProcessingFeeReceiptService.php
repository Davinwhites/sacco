<?php

namespace App\Services\Loans;

use App\Models\Member;
use App\Models\ProcessingFeeReceipt;
use App\Models\Tenant;
use App\Services\Accounting\JournalService;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProcessingFeeReceiptService
{
    public function __construct(
        private JournalService $journals,
        private AuditLogger $audit,
        private TenantContext $tenantContext,
    ) {}

    public function record(
        int $memberId,
        string $loanReference,
        string $amount,
        string $idempotencyKey,
        string $businessDate,
        int $collectorId,
    ): ProcessingFeeReceipt {
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'The processing fee must be a positive amount with at most two decimal places.',
            ]);
        }

        return DB::transaction(function () use (
            $memberId,
            $loanReference,
            $amount,
            $idempotencyKey,
            $businessDate,
            $collectorId,
        ): ProcessingFeeReceipt {
            $existing = ProcessingFeeReceipt::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (
                    (int) $existing->member_id !== $memberId
                    || $existing->loan_reference !== $loanReference
                    || bccomp($existing->amount, $amount, 2) !== 0
                    || $existing->business_date->toDateString() !== $businessDate
                ) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'This receipt key was already used for different details.',
                    ]);
                }

                return $existing;
            }

            $member = Member::query()->whereKey($memberId)->firstOrFail();
            if ($member->status !== 'active') {
                throw ValidationException::withMessages([
                    'member_id' => 'Processing-fee receipts can only be recorded for an active member.',
                ]);
            }

            $tenant = Tenant::query()->findOrFail($this->tenantContext->id());
            $reference = 'PF-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
            $journalId = $this->journals->post(
                $reference,
                $businessDate,
                "Loan processing fee {$loanReference} for {$member->member_no}",
                [
                    ['account_code' => $tenant->cash_account_code, 'debit' => $amount],
                    ['account_code' => $tenant->processing_fee_income_account_code, 'credit' => $amount],
                ],
                $collectorId,
            );

            $receipt = ProcessingFeeReceipt::query()->create([
                'member_id' => $member->id,
                'loan_reference' => $loanReference,
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'currency' => $tenant->currency,
                'business_date' => $businessDate,
                'journal_entry_id' => $journalId,
                'collected_by' => $collectorId,
            ]);

            $this->audit->log(
                'loan.processing_fee.received',
                $collectorId,
                ProcessingFeeReceipt::class,
                (int) $receipt->id,
                $reference,
                after: [
                    'member_id' => $member->id,
                    'loan_reference' => $loanReference,
                    'amount' => $amount,
                    'currency' => $tenant->currency,
                    'journal_entry_id' => $journalId,
                ],
            );

            return $receipt;
        });
    }
}
