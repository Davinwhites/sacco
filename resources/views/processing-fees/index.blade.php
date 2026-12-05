@extends('layouts.app')

@section('title', 'Loan processing fees')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">LOAN RECEIPTS</span>
            <h1>Processing fees</h1>
            <p class="muted">Receipts show fees actually received, the borrower, loan reference, and staff collector.</p>
        </div>
    </div>

    @can('fees.collect')
        <section class="panel">
            <div class="panel-heading">
                <div><span class="eyebrow">RECORD RECEIPT</span><h2>Fee received</h2></div>
            </div>
            <div class="notice-card">
                <strong>Record only money already received.</strong>
                <p>The fee amount is entered by staff and posted to cash and processing-fee income. This receipt is linked to the member and the loan reference you enter; it is not connected to a loan disbursement workflow.</p>
            </div>
            <form method="post" action="{{ route('processing-fees.store') }}" class="form-stack">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                <div class="form-grid">
                    <label>Member
                        <select name="member_id" required>
                            <option value="">Select a member</option>
                            @foreach ($members as $member)
                                <option value="{{ $member->id }}" @selected(old('member_id') == $member->id)>
                                    {{ $member->member_no }} · {{ $member->full_name }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>Loan reference<input name="loan_reference" value="{{ old('loan_reference') }}" maxlength="60" required></label>
                    <label>Amount received ({{ $activeTenant->currency }})<input type="number" name="amount" value="{{ old('amount') }}" min="0.01" step="0.01" required></label>
                    <label>Receipt date<input type="date" name="business_date" value="{{ old('business_date', now()->toDateString()) }}" required></label>
                </div>
                <button class="button button-primary" type="submit">Record fee receipt</button>
            </form>
        </section>
    @endcan

    <section class="panel">
        <div class="panel-heading">
            <div><span class="eyebrow">RECEIPT REGISTER</span><h2>Collected processing fees</h2></div>
        </div>
        <form method="get" action="{{ route('processing-fees.index') }}" class="search-form">
            <label>From date<input type="date" name="from" value="{{ $dates['from'] ?? '' }}"></label>
            <label>To date<input type="date" name="to" value="{{ $dates['to'] ?? '' }}"></label>
            <button class="button button-dark" type="submit">Apply period</button>
            <a class="button button-quiet" href="{{ route('processing-fees.index') }}">All dates</a>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Receipt</th><th>Member</th><th>Loan reference</th><th>Amount</th><th>Collected by</th></tr></thead>
                <tbody>
                    @forelse ($receipts as $receipt)
                        <tr>
                            <td>{{ $receipt->business_date }}</td>
                            <td class="mono">{{ $receipt->reference }}</td>
                            <td>{{ $receipt->full_name }}<small class="block muted">{{ $receipt->member_no }}</small></td>
                            <td class="mono">{{ $receipt->loan_reference }}</td>
                            <td>{{ $receipt->amount }} {{ $receipt->currency }}</td>
                            <td>{{ $receipt->collector_name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No processing-fee receipts were found for this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $receipts->links() }}</div>
    </section>

    <div class="notice-card">
        <strong>Recorded receipts are not a complete loan ledger.</strong>
        <p>This register records receipt of a fee and who entered it. Loan application, approval, disbursement, fee assessment, and repayment workflows are not yet connected.</p>
    </div>
@endsection
