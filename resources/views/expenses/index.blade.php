@extends('layouts.app')

@section('title', 'Operating expenses')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">ADMINISTRATION</span><h1>Operating expenses</h1><p class="muted">Record approved SACCO expenditure with a reason, date, and balanced journal entry.</p></div>
    </div>
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">NEW RECORD</span><h2>Record expenditure</h2></div></div>
        @if ($accounts->isEmpty())
            <div class="empty-state">No active expense ledger account is configured. Ask an accountant to configure the chart of accounts before recording expenditure.</div>
        @else
            <form method="post" action="{{ route('expenses.store') }}" class="form-grid">
                @csrf
                <label>Expense account
                    <select name="expense_account_id" required>
                        <option value="">Choose an expense category</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" @selected(old('expense_account_id') == $account->id)>{{ $account->code }} · {{ $account->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Amount ({{ $activeTenant->currency }})<input name="amount" inputmode="decimal" value="{{ old('amount') }}" required></label>
                <label>Business date<input type="date" name="business_date" value="{{ old('business_date', now()->toDateString()) }}" required></label>
                <label class="form-span">Reason / what the money was spent on<textarea name="reason" rows="3" maxlength="500" required>{{ old('reason') }}</textarea></label>
                <div class="form-actions"><button class="button button-primary" type="submit">Record expense</button></div>
            </form>
        @endif
    </section>
    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">AUDITED HISTORY</span><h2>Recorded expenditure</h2></div></div>
        <div class="table-wrap"><table><thead><tr><th>Date</th><th>Reference</th><th>Reason</th><th>Account</th><th>Amount</th><th>Recorded by</th></tr></thead><tbody>
            @forelse ($expenses as $expense)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($expense->business_date)->format('d M Y') }}</td><td class="mono">{{ $expense->reference }}</td><td>{{ $expense->reason }}</td><td>{{ $expense->code }} · {{ $expense->name }}</td><td>{{ $expense->amount }} {{ $activeTenant->currency }}</td><td>{{ $expense->user_name ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty-state">No operating expenses have been recorded.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $expenses->links() }}</div>
    </section>
@endsection
