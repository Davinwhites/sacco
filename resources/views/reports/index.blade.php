@extends('layouts.app')

@section('title', 'Financial reports')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">REPORTS & DOWNLOADS</span>
            <h1>Financial overview</h1>
            <p class="muted">Figures come from posted journal entries and recorded savings accounts for {{ $activeTenant->name }}.</p>
        </div>
    </div>

    <section class="panel">
        <form method="get" action="{{ route('reports.index') }}" class="search-form">
            <label>From date<input type="date" name="from" value="{{ $data['from'] ?? '' }}"></label>
            <label>To date<input type="date" name="to" value="{{ $data['to'] ?? '' }}"></label>
            <button class="button button-dark" type="submit">Apply period</button>
            <a class="button button-quiet" href="{{ route('reports.index') }}">All dates</a>
        </form>
    </section>

    <section class="stat-grid">
        <article class="stat-card"><span>Active clients</span><strong>{{ number_format($activeMembers) }}</strong><small>Current client records</small></article>
        <article class="stat-card"><span>Recorded active savings</span><strong>{{ \App\Domain\Support\Money::format($savingsBalance) }}</strong><small>{{ $activeTenant->currency }} · account balance total</small></article>
        <article class="stat-card"><span>Posted income</span><strong>{{ \App\Domain\Support\Money::format($income) }}</strong><small>{{ $activeTenant->currency }} · selected period</small></article>
        <article class="stat-card"><span>Net income</span><strong>{{ \App\Domain\Support\Money::format($netIncome) }}</strong><small>{{ $activeTenant->currency }} · income less expenses</small></article>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div><span class="eyebrow">LEDGER</span><h2>Account totals</h2></div>
            <span class="muted">{{ $data['from'] ?? 'All dates' }} — {{ $data['to'] ?? 'Today' }}</span>
        </div>
        <div class="notice-card">
            <strong>Ledger trial balance: {{ $isBalanced ? 'Balanced' : 'Out of balance' }}</strong>
            <p>Total debits must equal total credits. This is a system check over recorded journal lines, not an accountant's reconciliation or approval.</p>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Account</th><th>Type</th><th>Debits</th><th>Credits</th><th>Net income / expense</th></tr></thead>
                <tbody>
                    @forelse ($ledger as $row)
                        <tr>
                            <td><strong>{{ $row->code }}</strong> · {{ $row->name }}</td>
                            <td>{{ ucfirst($row->type) }}</td>
                            <td>{{ \App\Domain\Support\Money::format((string) $row->debits) }} {{ $activeTenant->currency }}</td>
                            <td>{{ \App\Domain\Support\Money::format((string) $row->credits) }} {{ $activeTenant->currency }}</td>
                            <td>
                                @if ($row->type === 'income')
                                    {{ \App\Domain\Support\Money::format(bcsub((string) $row->credits, (string) $row->debits, 2)) }}
                                @elseif ($row->type === 'expense')
                                    {{ \App\Domain\Support\Money::format(bcsub((string) $row->debits, (string) $row->credits, 2)) }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty-state">No chart-of-account entries are configured.</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr><th>Total</th><th></th><th>{{ \App\Domain\Support\Money::format($debits) }} {{ $activeTenant->currency }}</th><th>{{ \App\Domain\Support\Money::format($credits) }} {{ $activeTenant->currency }}</th><th></th></tr></tfoot>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">EXCEL-COMPATIBLE DOWNLOADS</span><h2>Download records</h2></div></div>
        <p class="muted">CSV files open in Excel and include the selected date range where applicable. Store exports securely; they may contain client or financial information.</p>
        <div class="action-list">
            <a href="{{ route('reports.export', ['dataset' => 'members'] + request()->query()) }}"><span class="action-icon">01</span><span><strong>Client register</strong><small>Account numbers, names, phone numbers, status and join date</small></span><span class="arrow">↓</span></a>
            <a href="{{ route('reports.export', ['dataset' => 'savings'] + request()->query()) }}"><span class="action-icon">02</span><span><strong>Savings transactions</strong><small>Posted deposits and withdrawals, account and staff reference</small></span><span class="arrow">↓</span></a>
            <a href="{{ route('reports.export', ['dataset' => 'processing-fees'] + request()->query()) }}"><span class="action-icon">03</span><span><strong>Loan processing fee receipts</strong><small>Client, loan reference, amount, receipt and collecting staff user</small></span><span class="arrow">↓</span></a>
            <a href="{{ route('reports.export', ['dataset' => 'loan-repayments'] + request()->query()) }}"><span class="action-icon">04</span><span><strong>Loan repayment register</strong><small>Payments, receipt references, allocation to interest/principal, and staff user</small></span><span class="arrow">↓</span></a>
            <a href="{{ route('reports.export', ['dataset' => 'loan-portfolio'] + request()->query()) }}"><span class="action-icon">05</span><span><strong>Loan balances</strong><small>Contracted total, payments recorded, principal and interest remaining</small></span><span class="arrow">↓</span></a>
            <a href="{{ route('reports.export', ['dataset' => 'ledger'] + request()->query()) }}"><span class="action-icon">06</span><span><strong>Journal ledger</strong><small>Posted journal lines with debit and credit entries</small></span><span class="arrow">↓</span></a>
            <a href="{{ route('reports.export', ['dataset' => 'audit'] + request()->query()) }}"><span class="action-icon">07</span><span><strong>Recorded audit events</strong><small>Available application activity events for this SACCO</small></span><span class="arrow">↓</span></a>
        </div>
    </section>

    <div class="notice-card">
        <strong>Important: reports reflect recorded data only.</strong>
        <p>Loan repayments are posted only for existing disbursed loans with consistent schedules. Payments allocate scheduled interest first and principal second; loan disbursement, arrears/default reporting, and penalties remain outside this workflow. Savings totals are recorded subledger balances and are not a reconciled bank balance. Verify all cash, loan receivable, interest, and savings mappings with an accountant; starter accounts are placeholders.</p>
    </div>
@endsection
