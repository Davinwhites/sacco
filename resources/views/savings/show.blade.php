@extends('layouts.app')

@section('title', $account->account_no)

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">SAVINGS ACCOUNT</span><h1 class="mono">{{ $account->account_no }}</h1><p class="muted"><a class="text-link" href="{{ route('members.show', $account->member) }}">{{ $account->member->full_name }} · {{ $account->member->member_no }}</a></p></div>
        <div class="balance-card"><span>Recorded balance</span><strong>{{ $account->balance }} <small>{{ $activeTenant->currency }}</small></strong><small>Reconciliation required before operational use</small></div>
    </div>
    @can('savings.deposit')
        <section class="panel deposit-panel">
            <div class="panel-heading"><div><span class="eyebrow">SAVINGS DEPOSIT</span><h2>Record a deposit</h2><p class="muted">Enter deposits only after funds have been received.</p></div></div>
            <form method="post" action="{{ route('savings.deposit', $account) }}" class="form-grid">
                @csrf
                <label>Amount ({{ $activeTenant->currency }})<input name="amount" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" placeholder="0.00" required></label>
                <label>Business date<input type="date" name="business_date" value="{{ now()->toDateString() }}" required></label>
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="form-actions"><button class="button button-primary" type="submit">Post deposit</button></div>
            </form>
        </section>
    @endcan
    @can('savings.withdraw.request')
        <section class="panel deposit-panel">
            <div class="panel-heading"><div><span class="eyebrow">CASHIER</span><h2>Request a withdrawal</h2><p class="muted">A separate credit approver must approve before funds are posted. No balance changes at request time.</p></div></div>
            <form method="post" action="{{ route('withdrawals.request', $account) }}" class="form-grid">
                @csrf
                <label>Amount ({{ $activeTenant->currency }})<input name="amount" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" placeholder="0.00" required></label>
                <label>Business date<input type="date" name="business_date" value="{{ now()->toDateString() }}" required></label>
                <label class="form-span">Reason <span class="muted">(do not include sensitive identity details)</span><input name="reason" maxlength="500"></label>
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="form-actions"><button class="button button-primary" type="submit">Submit for approval</button></div>
            </form>
        </section>
    @endcan
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">POSTED RECORDS</span><h2>Transactions</h2></div></div>
        <div class="table-wrap"><table><thead><tr><th>Date</th><th>Reference</th><th>Type</th><th>Amount</th><th>Reason</th></tr></thead><tbody>
        @forelse ($transactions as $transaction)
            <tr><td>{{ $transaction->business_date->format('d M Y') }}</td><td class="mono">{{ $transaction->reference }}</td><td>{{ ucfirst($transaction->type) }}</td><td>{{ $transaction->amount }} {{ $transaction->currency }}</td><td>{{ $transaction->reason ?: '—' }}</td></tr>
        @empty
            <tr><td colspan="5" class="empty-state">No posted transactions.</td></tr>
        @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $transactions->links() }}</div>
    </section>
    <p class="muted footnote">All withdrawals currently require independent approval. This conservative interim behavior and any future limits require board approval before production.</p>
@endsection
