<?php

use App\Services\Loans\RateFromPaymentService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class RateFromPaymentServiceTest extends TestCase
{
    public function test_derives_annual_rate_from_monthly_target_payment(): void
    {
        $rate = (new RateFromPaymentService)->annualPercent('10000.00', '888.49', 12, 'monthly');

        $this->assertEqualsWithDelta(12, (float) $rate, 0.02);
    }

    public function test_equal_principal_payments_produce_zero_rate(): void
    {
        $rate = (new RateFromPaymentService)->annualPercent('1200.00', '100.00', 12, 'monthly');

        $this->assertSame('0.0000', $rate);
    }

    public function test_rejects_target_payment_that_cannot_repay_the_principal(): void
    {
        $this->expectException(ValidationException::class);

        (new RateFromPaymentService)->annualPercent('1200.00', '99.99', 12, 'monthly');
    }
}
