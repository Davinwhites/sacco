@extends('layouts.app')

@section('title', 'Loan requisitions')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">{{ $isDisbursementApprover ? 'DISBURSEMENT REVIEW' : 'MEMBER REQUESTS' }}</span>
            <h1>{{ $isDisbursementApprover ? 'Loan disbursement approvals' : 'Loan requisitions' }}</h1>
            <p class="muted">{{ $isDisbursementApprover ? 'Review loans approved by another staff member before funds are recorded as disbursed.' : 'Review each request. Approval does not disburse the loan; a different credit approver must approve disbursement.' }}</p>
        </div>
        @can('loans.products.manage')
            <a class="text-link" href="{{ route('loan-products.index') }}">Manage loan products →</a>
        @endcan
    </div>
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Member</th><th>Product and request</th><th>Repayment estimate</th><th>Reason</th><th>Status / decision</th></tr></thead>
                <tbody>
                @forelse ($applications as $application)
                    <tr>
                        <td><strong>{{ $application->full_name }}</strong><small class="block muted">{{ $application->member_no }}</small><small class="block muted">Submitted {{ \Illuminate\Support\Carbon::parse($application->created_at)->format('d M Y') }}</small></td>
                        <td><strong>{{ $application->product_name }}</strong><small class="block">{{ $application->amount }} {{ $activeTenant->currency }}</small><small class="block muted">{{ $application->instalments }} {{ $application->payment_frequency }} instalments · expected payoff {{ $application->requested_due_date }}</small><small class="block muted">{{ $application->annual_rate_percent }}% annual, {{ $application->interest_method }} · submitted by {{ $application->preparer_name }}</small></td>
                        <td><strong>{{ \App\Domain\Support\Money::format((string) $application->quoted_total) }} {{ $activeTenant->currency }} estimated</strong><small class="block muted">Interest {{ \App\Domain\Support\Money::format((string) $application->quoted_interest) }} {{ $activeTenant->currency }}</small>
                            <details><summary>View schedule</summary><div class="table-wrap"><table><thead><tr><th>No.</th><th>Due</th><th>Principal</th><th>Interest</th><th>Total</th></tr></thead><tbody>
                                @foreach (json_decode($application->quote_schedule ?: '[]', true, 512, JSON_THROW_ON_ERROR) as $row)
                                    <tr><td>{{ $row['no'] }}</td><td>{{ $row['due_date'] }}</td><td>{{ $row['principal'] }}</td><td>{{ $row['interest'] }}</td><td>{{ $row['total'] }}</td></tr>
                                @endforeach
                            </tbody></table></div></details>
                        </td>
                        <td>{{ $application->reason }}</td>
                        <td>
                            <span class="status status-{{ in_array($application->status, ['approved', 'disbursed'], true) ? 'active' : ($application->status === 'rejected' ? 'closed' : 'frozen') }}">{{ $application->status === 'disbursed' ? 'Loan given' : str($application->status)->replace('_', ' ')->title() }}</span>
                            @if ($application->loan_no)
                                <small class="block muted">Issued as {{ $application->loan_no }} on {{ \Illuminate\Support\Carbon::parse($application->disbursed_on)->format('d M Y') }}</small>
                            @endif
                            @if ($application->decision_reason)<small class="block muted">Review note: {{ $application->decision_reason }}</small>@endif
                            @if ($application->disbursement_decision_reason)<small class="block muted">Disbursement note: {{ $application->disbursement_decision_reason }}</small>@endif
                            @if ($application->status === 'pending_approval' && ! $isDisbursementApprover)
                                <form method="post" action="{{ route('loan-applications.decision', $application->id) }}" class="form-stack">
                                    @csrf
                                    <label>Decision
                                        <select name="decision" required>
                                            <option value="approved">Approve request for separate disbursement review</option>
                                            <option value="rejected">Reject request</option>
                                        </select>
                                    </label>
                                    <label>Decision note <span class="muted">(required when rejecting)</span><input name="reason" maxlength="1000"></label>
                                    <button class="button button-primary" type="submit">Save request decision</button>
                                </form>
                            @elseif ($application->status === 'approved' && $isDisbursementApprover)
                                @if ((int) $application->decided_by === (int) auth()->id() || (int) $application->prepared_by === (int) auth()->id())
                                    <p class="muted">You cannot approve a disbursement for a request you prepared or approved.</p>
                                @else
                                    <p class="muted">The request has been approved. Disbursement requires this independent review.</p>
                                    <form method="post" action="{{ route('loan-applications.disbursement-decision', $application->id) }}" class="form-stack">
                                        @csrf
                                        <input type="hidden" name="decision" value="approved">
                                        <label>Date funds are given<input type="date" name="disbursed_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required></label>
                                        <button class="button button-primary" type="submit">Approve and disburse</button>
                                    </form>
                                    <form method="post" action="{{ route('loan-applications.disbursement-decision', $application->id) }}" class="form-stack">
                                        @csrf
                                        <input type="hidden" name="decision" value="rejected">
                                        <label>Rejection reason<input name="reason" maxlength="1000" required></label>
                                        <button class="button button-quiet" type="submit">Reject disbursement</button>
                                    </form>
                                @endif
                            @elseif ($application->status === 'approved')
                                <span class="muted">Awaiting independent disbursement approval.</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">No loan requests have been submitted.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $applications->links() }}</div>
    </section>
    <p class="muted footnote">A loan becomes active only after a different authorized credit approver confirms the disbursement and its date.</p>
@endsection
