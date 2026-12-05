<?php

namespace App\Domain\Loans;

use App\Domain\Support\Money;
use InvalidArgumentException;

/** Splits a payment across amounts due. The ORDER is a board policy: configurable, never hard-coded in callers. */
final class RepaymentAllocator
{
    public const DEFAULT_ORDER = ['fees', 'penalties', 'interest', 'principal'];

    /**
     * @param  array<string,string>  $due  e.g. ['fees'=>'0.00','penalties'=>'5000.00','interest'=>'20000.00','principal'=>'80000.00']
     * @param  string[]  $order
     * @return array{allocations:array<string,string>,overpayment:string}
     */
    public function allocate(string $payment, array $due, array $order = self::DEFAULT_ORDER, int $scale = 2): array
    {
        if (Money::cmp($payment, '0', $scale) <= 0) {
            throw new InvalidArgumentException('Payment must be positive.');
        }
        if (array_diff(array_keys($due), $order) || array_diff($order, array_keys($due))) {
            throw new InvalidArgumentException('Allocation order must list exactly the components due.');
        }
        $left = bcadd($payment, '0', $scale);
        $out = [];
        foreach ($order as $k) {
            if (Money::cmp($due[$k], '0', $scale) < 0) {
                throw new InvalidArgumentException("Negative amount due for $k.");
            }
            $take = Money::min($left, bcadd($due[$k], '0', $scale));
            $out[$k] = bcadd($take, '0', $scale);
            $left = bcsub($left, $take, $scale);
        }

        return ['allocations' => $out, 'overpayment' => $left];
    }
}
