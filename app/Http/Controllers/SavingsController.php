<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\SavingsAccount;
use App\Services\Audit\AuditLogger;
use App\Services\Savings\SavingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SavingsController extends Controller
{
    public function index(): View
    {
        $accounts = SavingsAccount::with('member')->orderBy('account_no')->paginate(20);

        return view('savings.index', compact('accounts'));
    }

    public function deposits(): View
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $accounts = SavingsAccount::query()
            ->with('member')
            ->where('status', 'active')
            ->whereHas('member', fn ($query) => $query->where('status', 'active'))
            ->orderBy('account_no')
            ->paginate(15, ['*'], 'accounts_page');
        $deposits = DB::table('savings_transactions as transactions')
            ->join('savings_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'transactions.savings_account_id')
                    ->on('accounts.tenant_id', '=', 'transactions.tenant_id');
            })
            ->join('members', function ($join): void {
                $join->on('members.id', '=', 'accounts.member_id')
                    ->on('members.tenant_id', '=', 'accounts.tenant_id');
            })
            ->leftJoin('users as posters', function ($join): void {
                $join->on('posters.id', '=', 'transactions.created_by')
                    ->on('posters.tenant_id', '=', 'transactions.tenant_id');
            })
            ->where('transactions.tenant_id', $tenantId)
            ->where('transactions.type', 'deposit')
            ->orderByDesc('transactions.business_date')
            ->orderByDesc('transactions.id')
            ->select([
                'transactions.reference',
                'transactions.business_date',
                'transactions.amount',
                'transactions.currency',
                'members.full_name',
                'members.member_no',
                'accounts.id as account_id',
                'accounts.account_no',
                'posters.name as posted_by',
            ])
            ->paginate(20, ['*'], 'deposits_page');

        return view('savings.deposits', compact('accounts', 'deposits'));
    }

    public function create(Member $member): View
    {
        return view('savings.create', compact('member'));
    }

    public function store(Request $request, Member $member): RedirectResponse
    {
        if ($member->status !== 'active') {
            throw ValidationException::withMessages(['member' => 'Savings accounts can only be opened for active members.']);
        }

        $data = $request->validate([
            'account_no' => ['required', 'string', 'max:30', Rule::unique('savings_accounts', 'account_no')->where('tenant_id', $request->user()->tenant_id)],
        ]);

        $account = DB::transaction(function () use ($member, $data, $request): SavingsAccount {
            $account = SavingsAccount::create([
                'member_id' => $member->id,
                'account_no' => $data['account_no'],
                'status' => 'active',
            ]);

            app(AuditLogger::class)->log(
                'savings_account.opened',
                (int) $request->user()->id,
                SavingsAccount::class,
                (int) $account->id,
                $account->account_no,
                after: ['account_no' => $account->account_no, 'status' => $account->status],
            );

            return $account;
        });

        return redirect()->route('members.show', $member)->with('status', 'Savings account opened.');
    }

    public function show(SavingsAccount $account): View
    {
        $account->load('member');
        $transactions = $account->transactions()->latest('business_date')->paginate(20);

        return view('savings.show', compact('account', 'transactions'));
    }

    public function deposit(Request $request, SavingsAccount $account, SavingsService $savings): RedirectResponse
    {
        if ($account->status !== 'active' || $account->member()->where('status', '!=', 'active')->exists()) {
            throw ValidationException::withMessages(['account' => 'Deposits require an active member and savings account.']);
        }

        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/', 'decimal:0,2', 'gt:0'],
            'business_date' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'max:80'],
        ]);

        $transaction = $savings->deposit(
            (int) $account->id,
            $data['amount'],
            $data['idempotency_key'],
            $data['business_date'],
            (int) $request->user()->id,
        );

        return redirect()->route('savings.show', $account)->with(
            'status',
            "Deposit posted as {$transaction->reference}.",
        );
    }
}
