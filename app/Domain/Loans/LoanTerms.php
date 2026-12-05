<?php

namespace App\Domain\Loans;

use InvalidArgumentException;

/** Board-approved terms for one loan. Values here MUST come from the approved loan product version. */
final class LoanTerms
{
    public const FLAT = 'flat';

    public const REDUCING = 'reducing';

    public function __construct(
        public readonly string $principal,
        public readonly string $annualRatePercent,
        public readonly int $instalments,
        public readonly string $frequency,      // daily, weekly, or monthly
        public readonly string $method,         // self::FLAT | self::REDUCING
        public readonly string $firstDueDate,   // Y-m-d
        public readonly int $roundingScale = 2, // 0 for whole shillings if the SACCO decides so
    ) {
        if (bccomp($principal, '0', 2) <= 0) {
            throw new InvalidArgumentException('Principal must be positive.');
        }
        if (bccomp($annualRatePercent, '0', 6) < 0) {
            throw new InvalidArgumentException('Rate cannot be negative.');
        }
        if ($instalments < 1) {
            throw new InvalidArgumentException('At least one instalment is required.');
        }
        if (! in_array($frequency, ['monthly', 'weekly', 'daily'], true)) {
            throw new InvalidArgumentException('Unsupported frequency.');
        }
        if (! in_array($method, [self::FLAT, self::REDUCING], true)) {
            throw new InvalidArgumentException('Unsupported interest method.');
        }
        if (! \DateTimeImmutable::createFromFormat('Y-m-d', $firstDueDate)) {
            throw new InvalidArgumentException('Bad first due date.');
        }
    }

    public function periodsPerYear(): int
    {
        return match ($this->frequency) {
            'daily' => 365,
            'weekly' => 52,
            default => 12,
        };
    }
}
