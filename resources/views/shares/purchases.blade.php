@extends('layouts.app')

@section('title', 'Share purchase requests')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">MEMBER TRANSACTIONS</span><h1>Share purchase requests</h1><p class="muted">Verify each payment against the SACCO’s official records before posting. Posting updates share units and the ledger.</p></div>
        @can('shares.manage')<a class="button button-quiet" href="{{ route('shares.settings') }}">Share settings</a>@endcan
    </div>
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Requested</th><th>Member</th><th>Units</th><th>Total</th><th>Payment method</th><th>Provider reference</th><th>Status</th><th>Review</th></tr></thead>
                <tbody>
                @forelse ($requests as $purchase)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($purchase->created_at)->format('d M Y, H:i') }}</td>
                        <td><strong>{{ $purchase->member_name }}</strong><small class="block muted">{{ $purchase->member_no }}</small></td>
                        <td>{{ number_format($purchase->units) }} <small class="block muted">{{ $purchase->unit_price }} per share</small></td>
                        <td>{{ \App\Domain\Support\Money::format($purchase->total_amount) }} {{ $activeTenant->currency }}</td>
                        <td>{{ str($purchase->payment_method)->replace('_', ' ')->title() }}</td>
                        <td class="mono">{{ $purchase->payment_reference ?: 'Savings transfer' }}</td>
                        <td><span class="status status-{{ $purchase->status === 'posted' ? 'active' : ($purchase->status === 'pending' ? 'frozen' : 'closed') }}">{{ ucfirst($purchase->status) }}</span></td>
                        <td>
                            @if ($purchase->status === 'pending')
                                <div class="share-review-actions">
                                    <form method="post" action="{{ route('shares.purchases.post', $purchase->id) }}" class="form-stack">
                                        @csrf
                                        <label class="check-row"><input type="checkbox" name="payment_verified" value="1" required> I independently verified the payment</label>
                                        <label>Verification note<input name="verification_note" maxlength="500" required></label>
                                        <button class="button button-primary" type="submit">Verify &amp; post</button>
                                    </form>
                                    <form method="post" action="{{ route('shares.purchases.reject', $purchase->id) }}" class="form-stack">
                                        @csrf
                                        <label>Reason for rejection<input name="review_note" minlength="5" maxlength="500" required></label>
                                        <button class="button button-quiet" type="submit">Reject request</button>
                                    </form>
                                </div>
                            @else
                                <span class="muted">{{ $purchase->requester_name ?: 'Member' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty-state">There are no share purchase requests.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <p class="muted portal-footnote">For mobile-money payments, independently confirm the provider transaction before posting. For savings-funded requests, the member balance is rechecked and debited atomically at posting.</p>
@endsection
