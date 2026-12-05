<?php

namespace App\Http\Controllers;

use App\Services\Accounting\JournalService;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OperatingExpenseController extends Controller
{
    public function index(TenantContext $tenantContext): View
    {
        $tenantId = $tenantContext->id();
        $accounts = DB::table('chart_of_accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'expense')
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);
        $expenses = DB::table('operating_expenses as expenses')
            ->join('chart_of_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'expenses.expense_account_id')
                    ->on('accounts.tenant_id', '=', 'expenses.tenant_id');
            })
            ->leftJoin('users', function ($join): void {
                $join->on('users.id', '=', 'expenses.created_by')
                    ->on('users.tenant_id', '=', 'expenses.tenant_id');
            })
            ->where('expenses.tenant_id', $tenantId)
            ->orderByDesc('expenses.business_date')
            ->orderByDesc('expenses.id')
            ->select([
                'expenses.id',
                'expenses.reference',
                'expenses.reason',
                'expenses.amount',
                'expenses.business_date',
                'accounts.code',
                'accounts.name',
                'users.name as user_name',
            ])
            ->paginate(20);

        return view('expenses.index', compact('accounts', 'expenses'));
    }

    public function store(Request $request, TenantContext $tenantContext, JournalService $journals): RedirectResponse
    {
        $data = $request->validate([
            'expense_account_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'business_date' => ['required', 'date'],
        ]);
        $tenantId = $tenantContext->id();
        $account = DB::table('chart_of_accounts')
            ->where('tenant_id', $tenantId)
            ->where('id', $data['expense_account_id'])
            ->where('type', 'expense')
            ->where('is_active', true)
            ->first();
        if (! $account) {
            throw ValidationException::withMessages(['expense_account_id' => 'Choose an active expense account belonging to this SACCO.']);
        }
        if (! DB::table('chart_of_accounts')
            ->where('tenant_id', $tenantId)
            ->where('code', DB::table('tenants')->where('id', $tenantId)->value('cash_account_code'))
            ->where('type', 'asset')
            ->where('is_active', true)
            ->exists()) {
            throw ValidationException::withMessages(['expense_account_id' => 'The SACCO cash ledger account is not configured. Ask an administrator to set up the chart of accounts.']);
        }

        $reference = 'EXP-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
        DB::transaction(function () use ($data, $account, $reference, $tenantId, $request, $journals): void {
            $journalId = $journals->post(
                $reference,
                $data['business_date'],
                'Operating expense: '.trim($data['reason']),
                [
                    ['account_code' => $account->code, 'debit' => $data['amount']],
                    ['account_code' => DB::table('tenants')->where('id', $tenantId)->value('cash_account_code'), 'credit' => $data['amount']],
                ],
                (int) $request->user()->id,
            );
            $expenseId = DB::table('operating_expenses')->insertGetId([
                'tenant_id' => $tenantId,
                'reference' => $reference,
                'reason' => trim($data['reason']),
                'amount' => $data['amount'],
                'business_date' => $data['business_date'],
                'journal_entry_id' => $journalId,
                'expense_account_id' => $account->id,
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            app(AuditLogger::class)->log(
                'expense.recorded',
                (int) $request->user()->id,
                'operating_expense',
                $expenseId,
                $reference,
                after: ['amount' => $data['amount'], 'reason' => trim($data['reason']), 'expense_account' => $account->code],
                tenantId: $tenantId,
            );
        });

        return redirect()->route('expenses.index')->with('status', "Expense {$reference} recorded and posted.");
    }
}
