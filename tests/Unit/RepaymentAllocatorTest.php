<?php

use App\Domain\Loans\RepaymentAllocator;
use PHPUnit\Framework\TestCase;

final class RepaymentAllocatorTest extends TestCase
{
    private array $due = ['fees' => '1000.00', 'penalties' => '5000.00', 'interest' => '20000.00', 'principal' => '80000.00'];

    public function test_partial_payment_follows_order(): void
    {
        $r = (new RepaymentAllocator)->allocate('10000.00', $this->due);
        $this->assertSame(['fees' => '1000.00', 'penalties' => '5000.00', 'interest' => '4000.00', 'principal' => '0.00'], $r['allocations']);
        $this->assertSame('0.00', $r['overpayment']);
    }

    public function test_overpayment_is_reported_not_lost(): void
    {
        $r = (new RepaymentAllocator)->allocate('120000.00', $this->due);
        $this->assertSame('80000.00', $r['allocations']['principal']);
        $this->assertSame('14000.00', $r['overpayment']);
    }

    public function test_allocations_plus_overpayment_equal_payment_with_custom_order(): void
    {
        $r = (new RepaymentAllocator)->allocate('33333.33', $this->due, ['interest', 'principal', 'fees', 'penalties']);
        $sum = bcadd(array_reduce($r['allocations'], fn ($c, $v) => bcadd($c, $v, 2), '0'), $r['overpayment'], 2);
        $this->assertSame('33333.33', $sum);
        $this->assertSame('20000.00', $r['allocations']['interest']);
    }

    public function test_rejects_bad_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RepaymentAllocator)->allocate('0', $this->due);
    }
}
