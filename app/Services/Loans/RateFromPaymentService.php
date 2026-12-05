<?php

namespace App\Services\Loans;

use App\Domain\Support\Money;
use Illuminate\Validation\ValidationException;

class RateFromPaymentService
{
    public function annualPercent(string $principal, string $payment, int $instalments, string $frequency): string
    {
        $periodsPerYear = match ($frequency) {
            'daily' => 365,
            'weekly' => 52,
            'monthly' => 12,
            default => throw ValidationException::withMessages(['payment_frequency' => 'Choose daily, weekly, or monthly payments.']),
        };
        $minimumPayment = bcdiv($principal, (string) $instalments, Money::WORK_SCALE);
        if (bccomp($payment, $minimumPayment, 2) < 0) {
            throw ValidationException::withMessages([
                'target_payment_amount' => 'The target payment is too low to repay this principal within the selected term.',
            ]);
        }
        if (bccomp($payment, $minimumPayment, 2) === 0) {
            return '0.0000';
        }

        $low = '0';
        $high = bcdiv('999.9999', bcmul('100', (string) $periodsPerYear, 8), 12);
        if (bccomp($this->paymentAtRate($principal, $high, $instalments), $payment, Money::WORK_SCALE) < 0) {
            throw ValidationException::withMessages([
                'target_payment_amount' => 'The target payment implies an interest rate above the supported maximum.',
            ]);
        }

        for ($iteration = 0; $iteration < 80; $iteration++) {
            $midpoint = bcdiv(bcadd($low, $high, 16), '2', 16);
            if (bccomp($this->paymentAtRate($principal, $midpoint, $instalments), $payment, Money::WORK_SCALE) < 0) {
                $low = $midpoint;
            } else {
                $high = $midpoint;
            }
        }

        $annualPercent = bcmul(bcmul($high, (string) $periodsPerYear, 16), '100', 8);
        if (bccomp($annualPercent, '999.9999', 4) > 0) {
            throw ValidationException::withMessages([
                'target_payment_amount' => 'The derived annual rate exceeds the supported maximum of 999.9999%.',
            ]);
        }

        return Money::round($annualPercent, 4);
    }

    private function paymentAtRate(string $principal, string $periodicRate, int $instalments): string
    {
        if (bccomp($periodicRate, '0', 16) === 0) {
            return bcdiv($principal, (string) $instalments, Money::WORK_SCALE);
        }
        $factor = bcpow(bcadd('1', $periodicRate, 16), (string) $instalments, 16);

        return bcdiv(
            bcmul(bcmul($principal, $periodicRate, 16), $factor, 16),
            bcsub($factor, '1', 16),
            Money::WORK_SCALE,
        );
    }
}
