<?php

namespace App\Services\Loans;

use App\Domain\Loans\LoanScheduleCalculator;
use App\Domain\Loans\LoanTerms;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class LoanQuoteService
{
    /**
     * @return array{instalments:int,frequency:string,interest:string,total:string,schedule:array<int,array{no:int,due_date:string,principal:string,interest:string,total:string,balance:string}>}
     */
    public function quote(object $version, string $amount, string $finalDueDate, ?CarbonImmutable $asOf = null): array
    {
        $asOf = ($asOf ?? CarbonImmutable::today())->startOfDay();
        $dueDate = CarbonImmutable::createFromFormat('!Y-m-d', $finalDueDate);
        if (! $dueDate || $dueDate->format('Y-m-d') !== $finalDueDate) {
            throw ValidationException::withMessages(['due_date' => 'Choose a valid final repayment date.']);
        }

        if (bccomp($amount, (string) $version->min_amount, 2) < 0
            || bccomp($amount, (string) $version->max_amount, 2) > 0) {
            throw ValidationException::withMessages([
                'amount' => "Amount must be between {$version->min_amount} and {$version->max_amount}.",
            ]);
        }

        $frequency = $version->payment_frequency ?? $version->frequency ?? 'monthly';
        $daysUntilDue = (int) $asOf->diffInDays($dueDate);
        $instalments = match ($frequency) {
            'daily' => $daysUntilDue,
            'weekly' => (int) ceil($daysUntilDue / 7),
            default => max(1, (($dueDate->year - $asOf->year) * 12) + $dueDate->month - $asOf->month),
        };
        if ($instalments < 1 || $instalments > (int) $version->max_instalments) {
            throw ValidationException::withMessages([
                'due_date' => "Choose a final repayment date within the product limit of {$version->max_instalments} {$frequency} instalments.",
            ]);
        }

        $anchorDay = (int) $asOf->format('j');
        $monthlyDueDate = static function (int $monthNumber) use ($asOf, $anchorDay): string {
            $month = $asOf->startOfMonth()->addMonths($monthNumber);
            $day = min($anchorDay, $month->daysInMonth);

            return $month->setDay($day)->toDateString();
        };

        $firstDueDate = match ($frequency) {
            'daily' => $asOf->addDay()->toDateString(),
            'weekly' => $asOf->addDays(7)->toDateString(),
            default => $monthlyDueDate(1),
        };
        $schedule = (new LoanScheduleCalculator)->calculate(new LoanTerms(
            $amount,
            (string) $version->annual_rate_percent,
            $instalments,
            $frequency,
            (string) $version->interest_method,
            $firstDueDate,
            (int) $version->rounding_scale,
        ));

        $interest = '0.00';
        $total = '0.00';
        foreach ($schedule as $index => $row) {
            $schedule[$index]['due_date'] = $index + 1 === $instalments ? $finalDueDate : match ($frequency) {
                'daily' => $asOf->addDays($index + 1)->toDateString(),
                'weekly' => $asOf->addDays(($index + 1) * 7)->toDateString(),
                default => $monthlyDueDate($index + 1),
            };
            $interest = bcadd($interest, $row['interest'], 2);
            $total = bcadd($total, $row['total'], 2);
        }

        return [
            'instalments' => $instalments,
            'frequency' => $frequency,
            'interest' => $interest,
            'total' => $total,
            'schedule' => $schedule,
        ];
    }
}
