<article class="panel statement-document">
    <header class="statement-header">
        <img class="statement-logo" src="{{ asset('images/awoye-logo.jpeg') }}" alt="AWOYE SACCO">
        @if ($canViewIdentity && $photoData)
            <img class="member-avatar" src="{{ $photoData }}" alt="Photo of {{ $member->full_name }}">
        @elseif ($canViewIdentity && $member->photo_path && ! $isMemberView)
            <img class="member-avatar" src="{{ route('members.photo', $member) }}" alt="Photo of {{ $member->full_name }}">
        @endif
        <div>
            <span class="eyebrow">{{ $activeTenant->name }}</span>
            <h2>Member account statement</h2>
            <p>Period: {{ \Illuminate\Support\Carbon::parse($dates['from'])->format('d M Y') }} – {{ \Illuminate\Support\Carbon::parse($dates['to'])->format('d M Y') }}</p>
        </div>
    </header>
    <dl class="member-detail-grid statement-member-details">
        <div><dt>Member name</dt><dd>{{ $member->full_name }}</dd></div>
        <div><dt>Account number</dt><dd>{{ $member->member_no }}</dd></div>
        @if ($canViewIdentity)<div><dt>National ID number</dt><dd>{{ $member->national_id_number ?: '—' }}</dd></div>@endif
        <div><dt>Location</dt><dd>{{ $member->location ?: '—' }}</dd></div>
        <div><dt>Statement date</dt><dd>{{ now()->format('d M Y') }}</dd></div>
        <div><dt>Savings opening balance</dt><dd>{{ \App\Domain\Support\Money::format($openingBalance) }} {{ $activeTenant->currency }}</dd></div>
        <div><dt>Savings closing balance</dt><dd>{{ \App\Domain\Support\Money::format($closingBalance) }} {{ $activeTenant->currency }}</dd></div>
        <div><dt>Total loan repayment due</dt><dd>{{ \App\Domain\Support\Money::format($loanTotals['total_due']) }} {{ $activeTenant->currency }}</dd></div>
        <div><dt>Loan payments recorded</dt><dd>{{ \App\Domain\Support\Money::format($loanTotals['total_paid']) }} {{ $activeTenant->currency }}</dd></div>
        <div><dt>Current loan balance remaining</dt><dd>{{ \App\Domain\Support\Money::format($loanTotals['outstanding']) }} {{ $activeTenant->currency }}</dd></div>
    </dl>
    <h3>Loan balances as of {{ now()->format('d M Y') }}</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Loan</th><th>Status</th><th>Original total due</th><th>Payments recorded</th><th>Remaining</th></tr></thead>
            <tbody>
            @forelse ($memberLoans as $loan)
                <tr>
                    <td class="mono">{{ $loan->loan_no }}</td>
                    <td>{{ str($loan->status)->replace('_', ' ')->title() }}</td>
                    <td>{{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['total_due']) }} {{ $activeTenant->currency }}</td>
                    <td>{{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['total_paid']) }} {{ $activeTenant->currency }}</td>
                    <td>{{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['outstanding']) }} {{ $activeTenant->currency }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-state">No loan balances are recorded.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Record</th><th>Reference</th><th>Description</th><th>Amount</th><th>Direction</th></tr></thead>
            <tbody>
            @forelse ($entries as $entry)
                <tr><td>{{ \Illuminate\Support\Carbon::parse($entry['date'])->format('d M Y') }}</td><td>{{ $entry['type'] }}</td><td class="mono">{{ $entry['reference'] }}</td><td>{{ $entry['description'] }}</td><td>{{ \App\Domain\Support\Money::format($entry['amount']) }} {{ $activeTenant->currency }}</td><td>{{ $entry['direction'] }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty-state">No savings, loan disbursement, or loan repayment records were found for this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="statement-disclaimer">This statement is generated from recorded application entries, not an independently reconciled financial statement. Confirm balances and payments with the SACCO before relying on them.</p>
</article>
