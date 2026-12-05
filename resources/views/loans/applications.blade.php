@extends('layouts.app')

@section('title', 'Loan requisitions')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">MEMBER REQUESTS</span>
            <h1>Loan requisitions</h1>
            <p class="muted">Approve a request to issue the loan and add it to the active repayment register.</p>
        </div>
        <a class="text-link" href="{{ route('loan-products.index') }}">Manage loan products →</a>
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
                            @if ($application->decision_reason)<small class="block muted">{{ $application->decision_reason }}</small>@endif
                            @if ($application->status === 'pending_approval')
                                <form method="post" action="{{ route('loan-applications.decision', $application->id) }}" class="form-stack">
                                    @csrf
                                    <label>Decision
                                        <select name="decision" required>
                                            <option value="approved">Approve and give loan</option>
                                            <option value="rejected">Reject request</option>
                                        </select>
                                    </label>
                                    <label>Decision note <span class="muted">(required when rejecting)</span><input name="reason" maxlength="1000"></label>
                                    <button class="button button-primary" type="submit">Save decision</button>
                                </form>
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
    <p class="muted footnote">Approving a request creates the loan, records the disbursement in the accounting journal, and makes its repayment schedule available in Loan repayments.</p>
@endsection
