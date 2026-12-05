<?php

use App\Domain\Loans\LoanScheduleCalculator;
use App\Domain\Loans\LoanTerms;
use PHPUnit\Framework\TestCase;

final class LoanScheduleCalculatorTest extends TestCase
{
    private function sum(array $rows, string $k): string
    {
        $t = '0';
        foreach ($rows as $r) {
            $t = bcadd($t, $r[$k], 2);
        }

        return $t;
    }

    public function test_flat_rate_12_months(): void
    {
        $rows = (new LoanScheduleCalculator)->calculate(new LoanTerms('1000000', '24', 12, 'monthly', 'flat', '2026-11-30'));
        $this->assertCount(12, $rows);
        $this->assertSame('240000.00', $this->sum($rows, 'interest'));
        $this->assertSame('1000000.00', $this->sum($rows, 'principal'));
        $this->assertSame('103333.33', $rows[0]['total']);
        $this->assertSame('0.00', $rows[11]['balance']);
    }

    public function test_reducing_balance_matches_independent_formula(): void
    {
        $rows = (new LoanScheduleCalculator)->calculate(new LoanTerms('1000000', '24', 12, 'monthly', 'reducing', '2026-11-30'));
        $r = 0.02;
        $expected = 1000000 * $r / (1 - (1 + $r) ** -12); // float used ONLY as an independent check
        $this->assertEqualsWithDelta($expected, (float) $rows[0]['total'], 0.02);
        $this->assertSame('1000000.00', $this->sum($rows, 'principal'));
        $this->assertSame('0.00', $rows[11]['balance']);
        $this->assertSame('20000.00', $rows[0]['interest']);
    }

    public function test_zero_interest_splits_principal_and_final_instalment_absorbs_rounding(): void
    {
        foreach (['flat', 'reducing'] as $m) {
            $rows = (new LoanScheduleCalculator)->calculate(new LoanTerms('100000', '0', 3, 'monthly', $m, '2026-11-01'));
            $this->assertSame('0.00', $this->sum($rows, 'interest'));
            $this->assertSame('33333.33', $rows[0]['principal']);
            $this->assertSame('33333.34', $rows[2]['principal']);
            $this->assertSame('100000.00', $this->sum($rows, 'principal'));
        }
    }

    public function test_month_end_due_dates_are_clamped(): void
    {
        $rows = (new LoanScheduleCalculator)->calculate(new LoanTerms('120000', '12', 4, 'monthly', 'flat', '2026-01-31'));
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30'], array_column($rows, 'due_date'));
    }

    public function test_weekly_and_whole_shilling_rounding(): void
    {
        $rows = (new LoanScheduleCalculator)->calculate(new LoanTerms('500000', '18', 10, 'weekly', 'reducing', '2026-11-02', 0));
        $this->assertSame('2026-11-09', $rows[1]['due_date']);
        $this->assertSame(500000, (int) array_sum(array_column($rows, 'principal')));
        $this->assertSame('0', $rows[9]['balance']);
    }

    public function test_daily_instalments_are_scheduled_on_consecutive_days(): void
    {
        $rows = (new LoanScheduleCalculator)->calculate(new LoanTerms('300.00', '0', 3, 'daily', 'reducing', '2026-11-02'));

        $this->assertSame(['2026-11-02', '2026-11-03', '2026-11-04'], array_column($rows, 'due_date'));
        $this->assertSame('300.00', $this->sum($rows, 'principal'));
        $this->assertSame('0.00', $rows[2]['balance']);
    }

    public function test_invalid_terms_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new LoanTerms('-5', '10', 12, 'monthly', 'flat', '2026-11-01');
    }
}
