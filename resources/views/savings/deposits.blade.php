@extends('layouts.app')

@section('title', 'Client deposits')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">SAVINGS</span><h1>Client deposits</h1><p class="muted">Review posted client deposits or choose an active savings account to record funds received.</p></div>
        <a class="button button-quiet" href="{{ route('savings.index') }}">All savings accounts</a>
    </div>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">POSTED TRANSACTIONS</span><h2>Deposit register</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Client</th><th>Account</th><th>Reference</th><th>Amount</th><th>Recorded by</th><th></th></tr></thead>
                <tbody>
                @forelse ($deposits as $deposit)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($deposit->business_date)->format('d M Y') }}</td>
                        <td><strong>{{ $deposit->full_name }}</strong><small class="block muted">{{ $deposit->member_no }}</small></td>
                        <td class="mono">{{ $deposit->account_no }}</td>
                        <td class="mono">{{ $deposit->reference }}</td>
                        <td>{{ \App\Domain\Support\Money::format($deposit->amount) }} {{ $deposit->currency }}</td>
                        <td>{{ $deposit->posted_by ?? '—' }}</td>
                        <td><a class="text-link" href="{{ route('savings.show', $deposit->account_id) }}">Open account</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty-state">No client deposits have been posted yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $deposits->links() }}</div>
    </section>

    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">RECORD A DEPOSIT</span><h2>Active client accounts</h2><p class="muted">Open an account to record a deposit after confirming that funds were received.</p></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Client</th><th>Account number</th><th>Savings account</th><th>Balance</th><th></th></tr></thead>
                <tbody>
                @forelse ($accounts as $account)
                    <tr>
                        <td>{{ $account->member->full_name }}</td>
                        <td class="mono">{{ $account->member->member_no }}</td>
                        <td class="mono">{{ $account->account_no }}</td>
                        <td>{{ \App\Domain\Support\Money::format($account->balance) }} {{ $activeTenant->currency }}</td>
                        <td>
                            @can('savings.deposit')
                                <a class="button button-quiet" href="{{ route('savings.show', $account) }}">Record deposit</a>
                            @else
                                <a class="text-link" href="{{ route('savings.show', $account) }}">View account</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">There are no active client savings accounts.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $accounts->links() }}</div>
    </section>
@endsection
