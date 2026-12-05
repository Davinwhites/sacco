@extends('layouts.app')

@section('title', 'Loan repayments')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">LOAN SERVICING</span>
            <h1>Loan balances & payments</h1>
            <p class="muted">Active borrowers appear here until their scheduled interest and principal have been fully paid. Payments are allocated to interest first, then principal.</p>
        </div>
        <a class="text-link" href="{{ route('reports.index') }}">Reports & downloads →</a>
    </div>

    <div class="notice-card">
        <strong>Verify the receipt before posting.</strong>
        <p>Enter the amount actually received, the payment date, and the receipt or bank reference. Each posting updates the loan schedule and accounting journal. Payments greater than the total remaining balance are rejected.</p>
    </div>

    @if ($approvedApplications->isNotEmpty())
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <span class="eyebrow">APPROVED, NOT YET ISSUED</span>
                    <h2>Approved borrowers missing from repayments</h2>
                    <p class="muted">These older approved requests do not have a loan record yet. Confirm the money was given before issuing them into the repayment register.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Member</th><th>Approved principal</th><th>Total scheduled</th><th>Approved on</th><th>Issue loan</th></tr></thead>
                    <tbody>
                    @foreach ($approvedApplications as $application)
                        <tr>
                            <td><strong>{{ $application->full_name }}</strong><small class="block muted">{{ $application->member_no }}</small><small class="block muted">Application #{{ $application->id }}</small></td>
                            <td>{{ \App\Domain\Support\Money::format((string) $application->amount) }} {{ $activeTenant->currency }}</td>
                            <td>{{ \App\Domain\Support\Money::format((string) $application->quoted_total) }} {{ $activeTenant->currency }}<small class="block muted">Interest {{ \App\Domain\Support\Money::format((string) $application->quoted_interest) }} {{ $activeTenant->currency }}</small></td>
                            <td>{{ \Illuminate\Support\Carbon::parse($application->created_at)->format('d M Y') }}<small class="block muted">Final due {{ $application->requested_due_date ?: 'not recorded' }}</small></td>
                            <td>
                                @can('loans.disburse')
                                    <form method="post" action="{{ route('loan-repayments.issue-approved', $application->id) }}" class="form-stack">
                                        @csrf
                                        <label>Date funds were given<input type="date" name="disbursed_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required></label>
                                        <button class="button button-primary" type="submit">Confirm given &amp; add loan</button>
                                    </form>
                                @else
                                    <span class="muted">Ask a system administrator to record the disbursement date.</span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Member / loan</th><th>Contracted total</th><th>Paid to date</th><th>Remaining balance</th><th>Record payment</th></tr></thead>
                <tbody>
                @forelse ($loans as $loan)
                    <tr>
                        <td>
                            <strong>{{ $loan->full_name }}</strong>
                            <small class="block muted">{{ $loan->member_no }}</small>
                            <small class="block mono">{{ $loan->loan_no }}</small>
                            <span class="status status-{{ $loan->status === 'active' ? 'active' : 'closed' }}">{{ ucfirst($loan->status) }}</span>
                        </td>
                        <td>{{ \App\Domain\Support\Money::format($loan->summary['total_due']) }} {{ $activeTenant->currency }}</td>
                        <td>{{ \App\Domain\Support\Money::format($loan->summary['total_paid']) }} {{ $activeTenant->currency }}</td>
                        <td>
                            <strong>{{ \App\Domain\Support\Money::format($loan->summary['outstanding']) }} {{ $activeTenant->currency }}</strong>
                            <small class="block muted">Principal {{ \App\Domain\Support\Money::format($loan->summary['principal_outstanding']) }} · interest {{ \App\Domain\Support\Money::format($loan->summary['interest_outstanding']) }}</small>
                        </td>
                        <td>
                            @if ($loan->status === 'active' && bccomp($loan->summary['outstanding'], '0', 2) > 0 && $loan->summary['schedule_valid'])
                                <form method="post" action="{{ route('loan-repayments.store', $loan->id) }}" class="form-stack">
                                    @csrf
                                    <input type="hidden" name="idempotency_key" value="{{ $loan->idempotency_key }}">
                                    <label>Amount received ({{ $activeTenant->currency }})
                                        <input name="amount" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" max="{{ $loan->summary['outstanding'] }}" required>
                                    </label>
                                    <label>Payment date<input type="date" name="business_date" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required></label>
                                    <label>Receipt / bank reference<input name="reference" maxlength="60" required></label>
                                    <button class="button button-primary" type="submit">Record received payment</button>
                                </form>
                            @elseif ($loan->status === 'active' && ! $loan->summary['schedule_valid'])
                                <span class="muted">Schedule missing or inconsistent; resolve it before recording a payment.</span>
                            @else
                                <span class="muted">No payment due.</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">No loans with outstanding balances are recorded. Fully paid borrowers are removed from this list.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $loans->links() }}</div>
    </section>

    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">RECENT ACTIVITY</span><h2>Recorded payments</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Receipt reference</th><th>Member</th><th>Loan</th><th>Amount received</th><th>Recorded by</th></tr></thead>
                <tbody>
                @forelse ($repayments as $repayment)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($repayment->business_date)->format('d M Y') }}</td>
                        <td class="mono">{{ $repayment->reference }}</td>
                        <td>{{ $repayment->full_name }}<small class="block muted">{{ $repayment->member_no }}</small></td>
                        <td class="mono">{{ $repayment->loan_no }}</td>
                        <td>{{ \App\Domain\Support\Money::format((string) $repayment->amount) }} {{ $activeTenant->currency }}</td>
                        <td>{{ $repayment->received_by ?: 'Unavailable' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty-state">No loan repayments have been recorded.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
