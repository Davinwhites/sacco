<?php

namespace App\Domain\Security;

use App\Domain\Support\Money;

/** Maker-checker rules: no self-approval; approver must hold the permission and have a sufficient limit. */
final class ApprovalPolicy
{
    /** @param array<string,?string> $limitsByRole role => max amount (null = unlimited). Board-approved values go here. */
    public function __construct(private array $limitsByRole) {}

    /** @return array{allowed:bool,reason:?string} */
    public function check(int $makerId, int $approverId, string $approverRole, string $permission, string $amount): array
    {
        if ($makerId === $approverId) {
            return ['allowed' => false, 'reason' => 'Self-approval is not allowed.'];
        }
        if (! PermissionMatrix::can($approverRole, $permission)) {
            return ['allowed' => false, 'reason' => 'Approver lacks permission.'];
        }
        if (! array_key_exists($approverRole, $this->limitsByRole)) {
            return ['allowed' => false, 'reason' => 'No approval limit defined for role.'];
        }
        $limit = $this->limitsByRole[$approverRole];
        if ($limit !== null && Money::cmp($amount, $limit) > 0) {
            return ['allowed' => false, 'reason' => 'Amount exceeds approver limit.'];
        }

        return ['allowed' => true, 'reason' => null];
    }
}
