@extends('layouts.app')

@section('title', 'Savings accounts')

@section('content')
    <div class="page-heading"><div><span class="eyebrow">SAVINGS</span><h1>Accounts</h1><p class="muted">Account balances shown here are operational records; reconcile to the ledger before use.</p></div></div>
    <section class="panel">
        <div class="table-wrap"><table><thead><tr><th>Account</th><th>Member</th><th>Status</th><th>Balance</th><th></th></tr></thead><tbody>
        @forelse ($accounts as $account)
            <tr><td class="mono">{{ $account->account_no }}</td><td>{{ $account->member->full_name }} <small class="block muted">{{ $account->member->member_no }}</small></td><td><span class="status status-{{ $account->status }}">{{ ucfirst($account->status) }}</span></td><td>{{ $account->balance }} {{ $activeTenant->currency }}</td><td><a class="text-link" href="{{ route('savings.show', $account) }}">Open →</a></td></tr>
        @empty
            <tr><td colspan="5" class="empty-state">No savings accounts are available.</td></tr>
        @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $accounts->links() }}</div>
    </section>
@endsection
