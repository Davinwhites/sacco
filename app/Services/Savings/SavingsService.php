<?php

namespace App\Services\Savings;

use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\Tenant;
use App\Services\Accounting\JournalService;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SavingsService
{
    public function __construct(
        private JournalService $journals,
        private AuditLogger $audit,
        private TenantContext $tenantContext,
    ) {}

    public function deposit(int $accountId, string $amount, string $idempotencyKey, string $date, ?int $userId = null): SavingsTransaction
    {
        return $this->move('deposit', $accountId, $amount, $idempotencyKey, $date, $userId);
    }

    public function withdraw(int $accountId, string $amount, string $idempotencyKey, string $date, ?int $userId = null): SavingsTransaction
    {
        return $this->move('withdrawal', $accountId, $amount, $idempotencyKey, $date, $userId);
    }

    /** Controlled reversal: posts opposite journal linked to the original; history is never edited or deleted. */
    public function reverse(int $transactionId, string $reason, string $idempotencyKey, string $date, ?int $userId = null): SavingsTransaction
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reason is required.');
        }

        return DB::transaction(function () use ($transactionId, $reason, $idempotencyKey, $date, $userId) {
            if ($existing = SavingsTransaction::where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }

            $orig = SavingsTransaction::whereKey($transactionId)->lockForUpdate()->firstOrFail();
            if ($orig->reversal_of_id !== null) {
                throw new InvalidArgumentException('A reversal cannot itself be reversed.');
            }
            if (SavingsTransaction::where('reversal_of_id', $orig->id)->exists()) {
                throw new InvalidArgumentException('Already reversed.');
            }

            $account = SavingsAccount::whereKey($orig->savings_account_id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $account->tenant_id === $this->tenantContext->id(), 404);
            $tenant = Tenant::query()->findOrFail($this->tenantContext->id());
            $cash = $tenant->cash_account_code;
            $liab = $tenant->member_savings_account_code;
            $wasDeposit = $orig->type === 'deposit';
            if ($wasDeposit && bccomp($account->balance, $orig->amount, 2) < 0) {
                throw new InvalidArgumentException('Cannot reverse: funds already withdrawn.');
            }
            $ref = 'R-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
            $lines = $wasDeposit
                ? [['account_code' => $liab, 'debit' => $orig->amount], ['account_code' => $cash, 'credit' => $orig->amount]]
                : [['account_code' => $cash, 'debit' => $orig->amount], ['account_code' => $liab, 'credit' => $orig->amount]];
            $journalId = $this->journals->post($ref, $date, "Reversal of {$orig->reference}: $reason", $lines, $userId, $orig->journal_entry_id);

            $account->balance = $wasDeposit ? bcsub($account->balance, $orig->amount, 2) : bcadd($account->balance, $orig->amount, 2);
            $account->save();

            $reversal = SavingsTransaction::create([
                'reference' => $ref, 'idempotency_key' => $idempotencyKey, 'savings_account_id' => $account->id,
                'type' => $wasDeposit ? 'withdrawal' : 'deposit', 'amount' => $orig->amount, 'currency' => $orig->currency,
                'business_date' => $date, 'journal_entry_id' => $journalId, 'reversal_of_id' => $orig->id,
                'reason' => $reason, 'created_by' => $userId,
            ]);

            $this->audit->log(
                'savings.transaction.reversed',
                $userId,
                SavingsTransaction::class,
                (int) $reversal->id,
                $reversal->reference,
                $reason,
                ['balance' => bcadd($account->balance, $wasDeposit ? $orig->amount : bcmul($orig->amount, '-1', 2), 2)],
                ['balance' => $account->balance, 'reversal_of_id' => $orig->id],
            );

            return $reversal;
        });
    }

    private function move(string $type, int $accountId, string $amount, string $key, string $date, ?int $userId): SavingsTransaction
    {
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            throw new InvalidArgumentException('Amount must be a positive number with at most 2 decimals.');
        }

        return DB::transaction(function () use ($type, $accountId, $amount, $key, $date, $userId) {
            // Retry-safe: the same key returns the original transaction, never a second posting.
            if ($existing = SavingsTransaction::where('idempotency_key', $key)->first()) {
                return $existing;
            }
            $account = SavingsAccount::whereKey($accountId)->lockForUpdate()->firstOrFail();
            if ($account->status !== 'active') {
                throw new InvalidArgumentException('Account is not active.');
            }
            if ($account->member()->where('status', '!=', 'active')->exists()) {
                throw new InvalidArgumentException('Member is not active.');
            }

            if ($type === 'withdrawal' && bccomp($account->balance, $amount, 2) < 0) {
                throw new InvalidArgumentException('Insufficient balance.');
            }

            $beforeBalance = $account->balance;
            $tenant = Tenant::query()->findOrFail($this->tenantContext->id());
            $cash = $tenant->cash_account_code;
            $liab = $tenant->member_savings_account_code;
            $ref = strtoupper(substr($type, 0, 1)).'-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
            $lines = $type === 'deposit'
                ? [['account_code' => $cash, 'debit' => $amount], ['account_code' => $liab, 'credit' => $amount]]
                : [['account_code' => $liab, 'debit' => $amount], ['account_code' => $cash, 'credit' => $amount]];

            $journalId = $this->journals->post($ref, $date, ucfirst($type)." {$account->account_no}", $lines, $userId);

            $account->balance = $type === 'deposit' ? bcadd($account->balance, $amount, 2) : bcsub($account->balance, $amount, 2);
            $account->save();

            $transaction = SavingsTransaction::create([
                'reference' => $ref, 'idempotency_key' => $key, 'savings_account_id' => $account->id,
                'type' => $type, 'amount' => $amount, 'currency' => $tenant->currency,
                'business_date' => $date, 'journal_entry_id' => $journalId, 'created_by' => $userId,
            ]);

            $this->audit->log(
                'savings.transaction.'.$type.'.posted',
                $userId,
                SavingsTransaction::class,
                (int) $transaction->id,
                $transaction->reference,
                before: ['balance' => $beforeBalance],
                after: ['balance' => $account->balance, 'amount' => $amount, 'currency' => $transaction->currency],
            );

            return $transaction;
        });
    }
}
