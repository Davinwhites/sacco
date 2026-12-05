<?php

namespace App\Domain\Loans;

use App\Domain\Support\Money;

/**
 * Builds a repayment schedule. Rounding differences are carried into the FINAL instalment
 * (an assumption to be confirmed by the accountant - see handoff document).
 */
final class LoanScheduleCalculator
{
    /** @return array<int,array{no:int,due_date:string,principal:string,interest:string,total:string,balance:string}> */
    public function calculate(LoanTerms $t): array
    {
        return $t->method === LoanTerms::FLAT ? $this->flat($t) : $this->reducing($t);
    }

    private function flat(LoanTerms $t): array
    {
        $s = $t->roundingScale;
        $W = Money::WORK_SCALE;
        $years = bcdiv((string) $t->instalments, (string) $t->periodsPerYear(), $W);
        $totalInterest = Money::round(bcmul(bcmul($t->principal, bcdiv($t->annualRatePercent, '100', $W), $W), $years, $W), $s);
        $perPrincipal = Money::round(bcdiv($t->principal, (string) $t->instalments, $W), $s);
        $perInterest = Money::round(bcdiv($totalInterest, (string) $t->instalments, $W), $s);

        $rows = [];
        $balance = bcadd($t->principal, '0', $s);
        $intLeft = $totalInterest;
        for ($i = 1; $i <= $t->instalments; $i++) {
            $last = $i === $t->instalments;
            $p = $last ? $balance : $perPrincipal;
            $in = $last ? $intLeft : $perInterest;
            $balance = bcsub($balance, $p, $s);
            $intLeft = bcsub($intLeft, $in, $s);
            $rows[] = $this->row($t, $i, $p, $in, $balance);
        }

        return $rows;
    }

    private function reducing(LoanTerms $t): array
    {
        $s = $t->roundingScale;
        $W = Money::WORK_SCALE;
        $n = $t->instalments;
        $r = bcdiv(bcdiv($t->annualRatePercent, '100', $W), (string) $t->periodsPerYear(), $W);

        if (bccomp($r, '0', $W) === 0) {
            $payment = Money::round(bcdiv($t->principal, (string) $n, $W), $s);
        } else {
            $pow = bcpow(bcadd('1', $r, $W), (string) $n, $W);
            $payment = Money::round(bcdiv(bcmul(bcmul($t->principal, $r, $W), $pow, $W), bcsub($pow, '1', $W), $W), $s);
        }

        $rows = [];
        $balance = bcadd($t->principal, '0', $s);
        for ($i = 1; $i <= $n; $i++) {
            $interest = Money::round(bcmul($balance, $r, $W), $s);
            $last = $i === $n;
            $principal = $last ? $balance : bcsub($payment, $interest, $s);
            if (bccomp($principal, $balance, $s) > 0) {
                $principal = $balance;
            }
            $balance = bcsub($balance, $principal, $s);
            $rows[] = $this->row($t, $i, $principal, $interest, $balance);
        }

        return $rows;
    }

    private function row(LoanTerms $t, int $i, string $p, string $in, string $balance): array
    {
        $s = $t->roundingScale;

        return [
            'no' => $i,
            'due_date' => $this->dueDate($t, $i),
            'principal' => bcadd($p, '0', $s),
            'interest' => bcadd($in, '0', $s),
            'total' => bcadd($p, $in, $s),
            'balance' => bcadd($balance, '0', $s),
        ];
    }

    /** Monthly: same day each month, clamped to month end. Weekly/daily: calendar intervals. */
    private function dueDate(LoanTerms $t, int $i): string
    {
        $first = new \DateTimeImmutable($t->firstDueDate);
        if ($t->frequency === 'weekly') {
            return $first->modify('+'.(($i - 1) * 7).' days')->format('Y-m-d');
        }
        if ($t->frequency === 'daily') {
            return $first->modify('+'.($i - 1).' days')->format('Y-m-d');
        }

        $day = (int) $first->format('j');
        $month = $first->modify('first day of this month')->modify('+'.($i - 1).' months');

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min($day, (int) $month->format('t')))->format('Y-m-d');
    }
}
