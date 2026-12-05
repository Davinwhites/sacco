@extends('layouts.app')

@section('title', 'Withdrawal approvals')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">WITHDRAWAL REVIEW</span><h1>Withdrawal approvals</h1><p class="muted">Review staff-submitted withdrawal requests. When you approve, the amount is posted and immediately deducted from the member's savings balance. The requester cannot approve their own request.</p></div>
    </div>
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">WAITING FOR REVIEW</span><h2>Pending withdrawal requests</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Member</th><th>Account</th><th>Amount</th><th>Requested by</th><th>Reason</th><th>Decision</th></tr></thead>
                <tbody>
                @forelse ($requests as $approval)
                    <tr>
                        <td><strong>{{ $approval->full_name }}</strong><small class="block muted">{{ $approval->member_no }}</small></td>
                        <td class="mono">{{ $approval->account_no }}</td>
                        <td>{{ $approval->amount }} {{ $activeTenant->currency }}</td>
                        <td>{{ $approval->requester_name }}{{ (int) $approval->requested_by === (int) auth()->id() ? ' (you)' : '' }}</td>
                        <td>{{ $approval->request_reason ?: '—' }}</td>
                        <td>
                            @if ((int) $approval->requested_by === (int) auth()->id())
                                <span class="status status-suspended">Cannot decide own request</span>
                            @else
                                <div class="decision-actions">
                                    <form method="post" action="{{ route('withdrawals.approve', $approval->id) }}">@csrf<button class="button button-primary" type="submit">Approve</button></form>
                                    <form method="post" action="{{ route('withdrawals.reject', $approval->id) }}" class="reject-form">@csrf<input name="reason" maxlength="500" placeholder="Reason for rejection" required><button class="button button-quiet" type="submit">Reject</button></form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty-state">No pending withdrawal requests.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $requests->links() }}</div>
    </section>
    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">POSTED WITHDRAWALS</span><h2>Withdrawal register</h2></div></div>
        <div class="table-wrap"><table><thead><tr><th>Date</th><th>Member</th><th>Account</th><th>Reference</th><th>Reason</th><th>Amount</th><th>Posted by</th></tr></thead><tbody>
            @forelse ($posted as $transaction)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($transaction->business_date)->format('d M Y') }}</td><td><strong>{{ $transaction->full_name }}</strong><small class="block muted">{{ $transaction->member_no }}</small></td><td class="mono">{{ $transaction->account_no }}</td><td class="mono">{{ $transaction->reference }}</td><td>{{ $transaction->reason ?: '—' }}</td><td>{{ $transaction->amount }} {{ $activeTenant->currency }}</td><td>{{ $transaction->posted_by ?: '—' }}</td></tr>
            @empty
                <tr><td colspan="7" class="empty-state">No withdrawals have been posted.</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="pagination">{{ $posted->links() }}</div>
    </section>
@endsection
