<?php

namespace App\Services\Savings;

use App\Models\ApprovalRequest;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawalWorkflowService
{
    public function __construct(
        private SavingsService $savings,
        private AuditLogger $audit,
    ) {}

    public function request(
        int $accountId,
        string $amount,
        string $idempotencyKey,
        string $businessDate,
        int $userId,
        ?string $reason = null,
    ): ApprovalRequest {
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => 'Amount must be a positive value with at most 2 decimal places.']);
        }

        return DB::transaction(function () use ($accountId, $amount, $idempotencyKey, $businessDate, $userId, $reason): ApprovalRequest {
            $existing = ApprovalRequest::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (
                    $existing->type !== 'savings_withdrawal'
                    || (int) $existing->subject_id !== $accountId
                    || bccomp($existing->amount, $amount, 2) !== 0
                    || $existing->business_date?->toDateString() !== $businessDate
                ) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for different details.']);
                }

                return $existing;
            }

            $account = SavingsAccount::whereKey($accountId)->lockForUpdate()->firstOrFail();
            if ($account->status !== 'active' || $account->member()->where('status', '!=', 'active')->exists()) {
                throw ValidationException::withMessages(['account' => 'The member and account must both be active.']);
            }
            if (bccomp($account->balance, $amount, 2) < 0) {
                throw ValidationException::withMessages(['amount' => 'Insufficient available balance.']);
            }

            $request = ApprovalRequest::create([
                'type' => 'savings_withdrawal',
                'subject_type' => SavingsAccount::class,
                'subject_id' => $account->id,
                'amount' => $amount,
                'status' => 'pending',
                'requested_by' => $userId,
                'idempotency_key' => $idempotencyKey,
                'business_date' => $businessDate,
                'request_reason' => $reason,
            ]);

            $this->audit->log(
                'savings.withdrawal.requested',
                $userId,
                SavingsAccount::class,
                (int) $account->id,
                $idempotencyKey,
                $reason,
                after: ['approval_request_id' => $request->id, 'amount' => $amount, 'status' => 'pending'],
            );

            return $request;
        });
    }

    public function approve(int $requestId, int $approverId): SavingsTransaction
    {
        return DB::transaction(function () use ($requestId, $approverId): SavingsTransaction {
            $request = ApprovalRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($request->type !== 'savings_withdrawal') {
                throw ValidationException::withMessages(['approval' => 'This approval is not a savings withdrawal.']);
            }

            $existingTransaction = SavingsTransaction::where('idempotency_key', $request->idempotency_key)->first();
            if ($request->status === 'approved' && $existingTransaction) {
                return $existingTransaction;
            }
            if ($request->status !== 'pending') {
                throw ValidationException::withMessages(['approval' => 'This request is no longer pending.']);
            }
            if ((int) $request->requested_by === $approverId) {
                throw new AuthorizationException('A requester cannot approve their own withdrawal.');
            }

            $account = SavingsAccount::whereKey($request->subject_id)->lockForUpdate()->firstOrFail();
            if ($account->status !== 'active' || $account->member()->where('status', '!=', 'active')->exists()) {
                throw ValidationException::withMessages(['approval' => 'The member and savings account must remain active.']);
            }
            if (bccomp($account->balance, $request->amount, 2) < 0) {
                throw ValidationException::withMessages(['approval' => 'The available balance changed; this withdrawal cannot be posted.']);
            }

            $transaction = $this->savings->withdraw(
                (int) $request->subject_id,
                $request->amount,
                $request->idempotency_key,
                $request->business_date->toDateString(),
                $approverId,
            );

            $request->update([
                'status' => 'approved',
                'decided_by' => $approverId,
                'decided_at' => now(),
            ]);

            $this->audit->log(
                'savings.withdrawal.approved',
                $approverId,
                SavingsAccount::class,
                (int) $request->subject_id,
                $transaction->reference,
                after: ['approval_request_id' => $request->id, 'status' => 'approved'],
            );

            return $transaction;
        });
    }

    public function reject(int $requestId, int $approverId, string $reason): ApprovalRequest
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        return DB::transaction(function () use ($requestId, $approverId, $reason): ApprovalRequest {
            $request = ApprovalRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($request->type !== 'savings_withdrawal' || $request->status !== 'pending') {
                throw ValidationException::withMessages(['approval' => 'This request is not pending.']);
            }
            if ((int) $request->requested_by === $approverId) {
                throw new AuthorizationException('A requester cannot reject their own withdrawal.');
            }

            $request->update([
                'status' => 'rejected',
                'decided_by' => $approverId,
                'decision_reason' => $reason,
                'decided_at' => now(),
            ]);
            $this->audit->log(
                'savings.withdrawal.rejected',
                $approverId,
                SavingsAccount::class,
                (int) $request->subject_id,
                $request->idempotency_key,
                $reason,
                after: ['approval_request_id' => $request->id, 'status' => 'rejected'],
            );

            return $request;
        });
    }
}
