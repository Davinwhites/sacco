<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\Loans\ProcessingFeeReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProcessingFeeController extends Controller
{
    public function index(Request $request): View
    {
        $dates = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $tenantId = (int) $request->user()->tenant_id;
        $receipts = DB::table('processing_fee_receipts as receipts')
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'receipts.member_id')
                    ->on('members.tenant_id', '=', 'receipts.tenant_id');
            })
            ->join('users as collectors', function ($join): void {
                $join->on('collectors.id', '=', 'receipts.collected_by')
                    ->on('collectors.tenant_id', '=', 'receipts.tenant_id');
            })
            ->where('receipts.tenant_id', $tenantId)
            ->when($dates['from'] ?? null, fn ($query, $from) => $query->whereDate('receipts.business_date', '>=', $from))
            ->when($dates['to'] ?? null, fn ($query, $to) => $query->whereDate('receipts.business_date', '<=', $to))
            ->orderByDesc('receipts.business_date')
            ->orderByDesc('receipts.id')
            ->select([
                'receipts.id',
                'receipts.reference',
                'receipts.loan_reference',
                'receipts.amount',
                'receipts.currency',
                'receipts.business_date',
                'members.member_no',
                'members.full_name',
                'collectors.name as collector_name',
            ])
            ->paginate(20)
            ->withQueryString();
        $members = Member::query()->where('status', 'active')->orderBy('member_no')->get(['id', 'member_no', 'full_name']);

        return view('processing-fees.index', [
            'receipts' => $receipts,
            'members' => $members,
            'idempotencyKey' => (string) Str::uuid(),
            'dates' => $dates,
        ]);
    }

    public function store(Request $request, ProcessingFeeReceiptService $fees): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'loan_reference' => ['required', 'string', 'max:60'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'business_date' => ['required', 'date'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $receipt = $fees->record(
            (int) $data['member_id'],
            trim($data['loan_reference']),
            $data['amount'],
            $data['idempotency_key'],
            $data['business_date'],
            (int) $request->user()->id,
        );

        return redirect()->route('processing-fees.index')->with(
            'status',
            "Processing fee {$receipt->reference} recorded and posted to the cashbook.",
        );
    }
}
