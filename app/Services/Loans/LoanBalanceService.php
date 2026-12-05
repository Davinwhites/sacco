<?php

namespace App\Services\Loans;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LoanBalanceService
{
    /**
     * @param  Collection<int, object>  $loans
     * @return array<int, array{total_due:string,total_paid:string,principal_outstanding:string,interest_outstanding:string,outstanding:string,schedule_valid:bool}>
     */
    public function summaries(Collection $loans, int $tenantId): array
    {
        if ($loans->isEmpty()) {
            return [];
        }

        $loanIds = $loans->pluck('id')->all();
        $schedules = DB::table('loan_schedules')
            ->where('tenant_id', $tenantId)
            ->whereIn('loan_id', $loanIds)
            ->get(['loan_id', 'principal_due', 'interest_due', 'principal_paid', 'interest_paid'])
            ->groupBy('loan_id');
        $payments = DB::table('loan_repayments')
            ->where('tenant_id', $tenantId)
            ->whereIn('loan_id', $loanIds)
            ->select('loan_id', DB::raw('SUM(amount) as total_paid'))
            ->groupBy('loan_id')
            ->pluck('total_paid', 'loan_id');

        $summaries = [];
        foreach ($loans as $loan) {
            $totalDue = '0.00';
            $interestOutstanding = '0.00';
            $scheduledPrincipalRemaining = '0.00';
            $scheduleValid = $schedules->has($loan->id);
            foreach ($schedules->get($loan->id, collect()) as $schedule) {
                $totalDue = bcadd($totalDue, bcadd((string) $schedule->principal_due, (string) $schedule->interest_due, 2), 2);
                $principalRemaining = bcsub((string) $schedule->principal_due, (string) $schedule->principal_paid, 2);
                $interestRemaining = bcsub((string) $schedule->interest_due, (string) $schedule->interest_paid, 2);
                if (bccomp($principalRemaining, '0', 2) < 0 || bccomp($interestRemaining, '0', 2) < 0) {
                    $scheduleValid = false;
                } else {
                    $scheduledPrincipalRemaining = bcadd($scheduledPrincipalRemaining, $principalRemaining, 2);
                }
                if (bccomp($interestRemaining, '0', 2) > 0) {
                    $interestOutstanding = bcadd($interestOutstanding, $interestRemaining, 2);
                }
            }
            $principalOutstanding = bcadd((string) $loan->principal_outstanding, '0', 2);
            if (bccomp($scheduledPrincipalRemaining, $principalOutstanding, 2) !== 0) {
                $scheduleValid = false;
            }
            if ($totalDue === '0.00') {
                $totalDue = bcadd((string) $loan->principal, '0', 2);
            }

            $outstanding = bcadd($principalOutstanding, $interestOutstanding, 2);
            $summaries[$loan->id] = [
                'total_due' => $totalDue,
                'total_paid' => bcadd((string) ($payments->get($loan->id) ?? '0'), '0', 2),
                'principal_outstanding' => $principalOutstanding,
                'interest_outstanding' => $interestOutstanding,
                'outstanding' => $outstanding,
                'schedule_valid' => $scheduleValid,
            ];
        }

        return $summaries;
    }
}
