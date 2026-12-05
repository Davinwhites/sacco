@extends('layouts.app')

@section('title', 'Savings statement')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">YOUR SAVINGS</span>
            <h1>Account statement</h1>
            <p class="muted">Account <span class="mono">{{ $account->account_no }}</span> · {{ $member->full_name }}</p>
        </div>
        <div class="balance-card">
            <span>Recorded balance</span>
            <strong>{{ $account->balance }} <small>{{ $activeTenant->currency }}</small></strong>
            <small>Confirm with your SACCO office before relying on this figure.</small>
        </div>
    </div>

    <section class="panel">
        <div class="panel-heading">
            <div><span class="eyebrow">TRANSACTION HISTORY</span><h2>Posted transactions</h2></div>
            <a class="text-link" href="{{ route('portal.home') }}">← My account</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Reference</th><th>Transaction</th><th>Amount</th><th>Note</th></tr></thead>
                <tbody>
                @forelse ($transactions as $transaction)
                    <tr>
                        <td>{{ $transaction->business_date->format('d M Y') }}</td>
                        <td class="mono">{{ $transaction->reference }}</td>
                        <td>{{ ucfirst($transaction->type) }}</td>
                        <td>{{ $transaction->amount }} {{ $transaction->currency }}</td>
                        <td>{{ $transaction->reason ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">No posted transactions are available.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $transactions->links() }}</div>
    </section>
    <p class="muted portal-footnote">This online view is not a bank-certified statement. Please contact the SACCO office for an official copy or to report a discrepancy.</p>
@endsection
