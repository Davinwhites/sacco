<?php

namespace App\Http\Controllers;

use App\Services\Loans\LoanBalanceService;
use App\Services\Loans\LoanRepaymentService;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoanRepaymentController extends Controller
{
    public function index(TenantContext $tenantContext, LoanBalanceService $balances): View
    {
        $tenantId = $tenantContext->id();
        $loans = DB::table('loans')
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'loans.member_id')
                    ->on('members.tenant_id', '=', 'loans.tenant_id');
            })
            ->where('loans.tenant_id', $tenantId)
            ->where('loans.status', 'active')
            ->orderByDesc('loans.disbursed_on')
            ->select([
                'loans.id',
                'loans.loan_no',
                'loans.principal',
                'loans.principal_outstanding',
                'loans.status',
                'loans.disbursed_on',
                'members.full_name',
                'members.member_no',
            ])
            ->paginate(25);
        $summaries = $balances->summaries($loans->getCollection(), $tenantId);
        $loans->getCollection()->transform(function (object $loan) use ($summaries): object {
            $loan->summary = $summaries[$loan->id];
            $loan->idempotency_key = (string) Str::uuid();

            return $loan;
        });

        $repayments = DB::table('loan_repayments as repayments')
            ->join('loans', function ($join): void {
                $join->on('loans.id', '=', 'repayments.loan_id')
                    ->on('loans.tenant_id', '=', 'repayments.tenant_id');
            })
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'loans.member_id')
                    ->on('members.tenant_id', '=', 'loans.tenant_id');
            })
            ->leftJoin('users', function ($join): void {
                $join->on('users.id', '=', 'repayments.created_by')
                    ->on('users.tenant_id', '=', 'repayments.tenant_id');
            })
            ->where('repayments.tenant_id', $tenantId)
            ->orderByDesc('repayments.business_date')
            ->orderByDesc('repayments.id')
            ->limit(30)
            ->get([
                'repayments.id',
                'repayments.reference',
                'repayments.amount',
                'repayments.business_date',
                'loans.loan_no',
                'members.full_name',
                'members.member_no',
                'users.name as received_by',
            ]);

        return view('loans.repayments', compact('loans', 'repayments'));
    }

    public function store(
        Request $request,
        int $loan,
        TenantContext $tenantContext,
        LoanRepaymentService $repayments,
    ): RedirectResponse {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'business_date' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['required', 'string', 'max:60'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $data['reference'] = trim($data['reference']);
        if ($data['reference'] === '') {
            throw ValidationException::withMessages(['reference' => 'Enter the receipt or bank reference.']);
        }

        $result = $repayments->post(
            $loan,
            $data['amount'],
            $data['business_date'],
            $data['reference'],
            $data['idempotency_key'],
            (int) $request->user()->id,
        );

        return redirect()->route('loan-repayments.index')
            ->with('status', $result['duplicate']
                ? "Payment {$result['reference']} was already recorded; the remaining balance is {$result['outstanding']}."
                : "Payment {$result['reference']} recorded. Remaining loan balance: {$result['outstanding']}.");
    }
}
