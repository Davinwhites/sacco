@extends('layouts.app')

@section('title', 'My account')

@section('content')
    <section class="member-overview" id="member-home" aria-label="Your account overview">
        <div class="member-identity">
            <div class="member-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($member->full_name)->explode(' ')->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('') }}</div>
            <div>
                <span class="member-kicker">{{ $activeTenant->name ?? 'SACCO' }}</span>
                <h1>{{ $member->full_name }}</h1>
                <p>Member no. <span class="mono">{{ $member->member_no }}</span></p>
            </div>
            <span class="member-status">{{ ucfirst($member->status) }}</span>
        </div>
        <div class="member-balance-card">
            <div class="member-balance-heading">
                <span>Total savings balance</span>
                <a href="{{ route('portal.statement.full') }}" aria-label="Open your full account statement">↗</a>
            </div>
            <strong>{{ \App\Domain\Support\Money::format($savingsBalance) }} <small>{{ $activeTenant->currency }}</small></strong>
            <span class="member-balance-caption">Recorded across {{ $accounts->count() }} linked {{ \Illuminate\Support\Str::plural('account', $accounts->count()) }}</span>
            <div class="member-account-list">
                @forelse ($accounts as $account)
                    <a href="{{ route('portal.statement', $account) }}" class="member-account-row">
                        <span><small>SAVINGS ACCOUNT</small><strong>{{ $account->account_no }}</strong></span>
                        <strong>{{ \App\Domain\Support\Money::format((string) $account->balance) }} {{ $activeTenant->currency }}</strong>
                    </a>
                @empty
                    <p class="member-empty-account">No savings account is linked yet.</p>
                @endforelse
            </div>
            <div class="member-share-summary">
                <span><small>SHARE CAPITAL</small><strong>{{ \App\Domain\Support\Money::format($shareBalance) }} {{ $activeTenant->currency }}</strong></span>
                <span><small>SHARES HELD</small><strong>{{ number_format($shareUnits) }}</strong></span>
            </div>
        </div>
    </section>

    @if ($member->status !== 'active')
        <div class="notice-card portal-notice">
            <strong>Your membership is {{ $member->status }}.</strong>
            <p>You can review the information shown here. Contact your SACCO office if you believe the status is incorrect.</p>
        </div>
    @endif

    <nav class="member-actions" aria-label="Account shortcuts">
        @if ($canViewLoans)
            <a class="member-action member-action-loans" href="{{ route('portal.loans') }}"><span aria-hidden="true">↗</span><strong>Loans</strong><small>Explore and apply</small></a>
        @endif
        <a class="member-action member-action-deposit" href="{{ route('portal.statement.full') }}"><span aria-hidden="true">＋</span><strong>Deposits</strong><small>View posted deposits</small></a>
        <a class="member-action member-action-withdraw" href="#withdrawals"><span aria-hidden="true">↗</span><strong>Withdraw</strong><small>Request a withdrawal</small></a>
        <a class="member-action member-action-shares" href="{{ route('portal.shares.index') }}"><span aria-hidden="true">↗</span><strong>Buy Shares</strong><small>View and buy shares</small></a>
    </nav>

    <section class="member-recent-transactions">
        <div class="panel-heading"><div><span class="eyebrow">YOUR ACCOUNT ACTIVITY</span><h2>Recent transactions</h2></div><a class="text-link" href="{{ route('portal.statement.full') }}">See statement →</a></div>
        @forelse ($recentTransactions as $transaction)
            <article class="member-transaction-row">
                <span class="member-transaction-icon {{ $transaction->type === 'deposit' ? 'member-transaction-credit' : 'member-transaction-debit' }}" aria-hidden="true">{{ $transaction->type === 'deposit' ? '↓' : '↑' }}</span>
                <span class="member-transaction-details"><strong>{{ $transaction->reason ?: ucfirst($transaction->type) }}</strong><small>{{ $transaction->account_no }} · {{ \Illuminate\Support\Carbon::parse($transaction->business_date)->format('d M Y') }}</small></span>
                <strong class="{{ $transaction->type === 'deposit' ? 'member-amount-credit' : 'member-amount-debit' }}">{{ $transaction->type === 'withdrawal' ? '−' : '+' }}{{ \App\Domain\Support\Money::format((string) $transaction->amount) }} {{ $transaction->currency }}</strong>
            </article>
        @empty
            <p class="member-share-muted">No savings transactions have been recorded yet.</p>
        @endforelse
    </section>

    <section class="panel portal-section" id="savings-accounts">
        <div class="panel-heading">
            <div><span class="eyebrow">YOUR SAVINGS</span><h2>Savings accounts</h2></div>
            <a class="button button-quiet" href="{{ route('portal.statement.full') }}">View full statement</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Account</th><th>Status</th><th>Balance</th><th></th></tr></thead>
                <tbody>
                @forelse ($accounts as $account)
                    <tr>
                        <td class="mono">{{ $account->account_no }}</td>
                        <td><span class="status status-{{ $account->status }}">{{ ucfirst($account->status) }}</span></td>
                        <td>{{ $account->balance }} {{ $activeTenant->currency }}</td>
                        <td><a class="text-link" href="{{ route('portal.statement', $account) }}">View statement →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty-state">No savings accounts are currently linked to your membership.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="muted portal-footnote">Balances are application records and may not yet reflect a completed reconciliation. Contact your SACCO office to confirm before making financial decisions.</p>
    </section>

    <div id="withdrawals" class="member-withdrawals">
    @if ($member->status === 'active' && $withdrawableAccounts->isNotEmpty())
        <section class="panel portal-section">
            <div class="panel-heading">
                <div><span class="eyebrow">SAVINGS ACCESS</span><h2>Request a withdrawal</h2><p class="muted">A separate SACCO approver must approve your request. Your savings balance will not change until it is approved and posted.</p></div>
            </div>
            <div class="content-grid">
                @foreach ($withdrawableAccounts as $account)
                    <article class="form-card">
                        <h3 class="mono">{{ $account->account_no }}</h3>
                        <p class="muted">Available recorded balance: {{ $account->balance }} {{ $activeTenant->currency }}</p>
                        <form method="post" action="{{ route('portal.withdrawal.request', $account) }}" class="form-grid">
                            @csrf
                            <label>Amount ({{ $activeTenant->currency }})<input name="amount" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" placeholder="0.00" value="{{ old('amount') }}" required></label>
                            <label>Request date<input type="date" name="business_date" value="{{ now()->toDateString() }}" required></label>
                            <label class="form-span">Reason <span class="muted">(do not include sensitive identity details)</span><input name="reason" maxlength="500" value="{{ old('reason') }}"></label>
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <div class="form-actions"><button class="button button-primary" type="submit">Submit for approval</button></div>
                        </form>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">SAVINGS ACTIVITY</span><h2>Your withdrawal requests</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Submitted</th><th>Account</th><th>Requested</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($withdrawalRequests as $withdrawalRequest)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($withdrawalRequest->created_at)->format('d M Y') }}</td>
                        <td class="mono">{{ $withdrawalRequest->account_no }}</td>
                        <td>{{ \App\Domain\Support\Money::format($withdrawalRequest->amount) }} {{ $activeTenant->currency }}</td>
                        <td><span class="status status-{{ $withdrawalRequest->status === 'pending' ? 'frozen' : ($withdrawalRequest->status === 'approved' ? 'active' : 'closed') }}">{{ $withdrawalRequest->status === 'approved' ? 'Approved and posted' : ucfirst($withdrawalRequest->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty-state">You have no withdrawal requests.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    </div>

    <section class="panel portal-section">
        <div class="panel-heading">
            <div><span class="eyebrow">HELP & SUPPORT</span><h2>Submit a support request</h2></div>
        </div>
        <form method="post" action="{{ route('portal.support.store') }}" class="form-grid">
            @csrf
            <label>Category
                <select name="category" required>
                    <option value="general" @selected(old('category') === 'general')>General</option>
                    <option value="account" @selected(old('category') === 'account')>Account</option>
                    <option value="savings" @selected(old('category') === 'savings')>Savings</option>
                    <option value="loan" @selected(old('category') === 'loan')>Loan</option>
                    <option value="other" @selected(old('category') === 'other')>Other</option>
                </select>
            </label>
            <label>Priority
                <select name="priority">
                    <option value="normal" @selected(old('priority') === 'normal')>Normal</option>
                    <option value="high" @selected(old('priority') === 'high')>High</option>
                    <option value="urgent" @selected(old('priority') === 'urgent')>Urgent</option>
                </select>
            </label>
            <label class="form-span">Subject<input name="subject" value="{{ old('subject') }}" maxlength="160" required></label>
            <label class="form-span">Message<textarea name="message" rows="5" maxlength="2000" placeholder="Briefly describe the issue or question." required>{{ old('message') }}</textarea></label>
            <div class="form-actions"><button class="button button-primary" type="submit">Send support request</button></div>
        </form>
    </section>

    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">HELP HISTORY</span><h2>Your support requests</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Submitted</th><th>Category</th><th>Subject</th><th>Status</th><th>Staff response</th></tr></thead>
                <tbody>
                @forelse ($supportTickets as $ticket)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($ticket->created_at)->format('d M Y, H:i') }}</td>
                        <td>{{ ucfirst($ticket->category) }}</td>
                        <td><strong>{{ $ticket->subject }}</strong></td>
                        <td><span class="status status-{{ $ticket->status === 'new' ? 'frozen' : ($ticket->status === 'closed' ? 'closed' : 'active') }}">{{ str($ticket->status)->replace('_', ' ')->title() }}</span></td>
                        <td>{{ $ticket->response ? \Illuminate\Support\Str::limit($ticket->response, 120) : 'Awaiting SACCO review' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">No support requests have been submitted yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($canViewLoans)
    <section class="panel portal-section member-loan-panel" id="loan-section">
        <div class="panel-heading"><div><span class="eyebrow">BORROWING</span><h2>Request a loan</h2><p class="muted">The SACCO sets the repayment frequency and rate. Review the estimated schedule before submitting your request.</p></div></div>
        @if ($member->status !== 'active')
            <div class="empty-state">Loan requests require active membership. Please contact your SACCO office if your status needs review.</div>
        @elseif ($loanProducts->isEmpty())
            <div class="empty-state">There are no active loan products available. Please contact the SACCO office.</div>
        @else
            <form method="post" action="{{ route('portal.loan.quote') }}" class="form-grid">
                @csrf
                <label>Loan product
                    <select name="product_id" required>
                        <option value="">Choose a product</option>
                        @foreach ($loanProducts as $product)
                            <option value="{{ $product->product_id }}" data-expected-date="{{ $product->expected_repayment_date }}" @selected(old('product_id') == $product->product_id)>{{ $product->name }} · {{ $product->annual_rate_percent }}% annual ({{ $product->payment_frequency }} / {{ $product->interest_method }}) · due {{ $product->expected_repayment_date ? \Illuminate\Support\Carbon::parse($product->expected_repayment_date)->format('d M Y') : 'date selected by you' }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Amount requested ({{ $activeTenant->currency }})<input name="amount" inputmode="decimal" value="{{ old('amount') }}" required></label>
                <label>Expected final repayment date<input id="loan-due-date" type="date" name="due_date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('due_date') }}"><small id="loan-due-date-help" class="muted">The selected product sets this payoff date.</small></label>
                <label class="form-span">Reason for the loan<textarea name="reason" rows="3" minlength="10" maxlength="1000" required>{{ old('reason') }}</textarea></label>
                <div class="form-actions"><button class="button button-primary" type="submit">Calculate repayment estimate</button></div>
            </form>
        @endif
    </section>
    <script>
        const loanProduct = document.querySelector('select[name="product_id"]');
        const loanDueDate = document.getElementById('loan-due-date');
        const loanDueDateHelp = document.getElementById('loan-due-date-help');
        const updateLoanDueDate = () => {
            const expectedDate = loanProduct.selectedOptions[0]?.dataset.expectedDate || '';
            loanDueDate.readOnly = Boolean(expectedDate);
            loanDueDate.required = !expectedDate;
            if (expectedDate) loanDueDate.value = expectedDate;
            loanDueDateHelp.textContent = expectedDate
                ? 'This product has a fixed expected payoff date set by the SACCO.'
                : 'Choose your expected final repayment date.';
        };
        loanProduct.addEventListener('change', updateLoanDueDate);
        updateLoanDueDate();
    </script>

    <section class="content-grid portal-section">
        <article class="panel">
            <div class="panel-heading"><div><span class="eyebrow">LOAN APPLICATIONS</span><h2>Application status</h2></div></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Product</th><th>Requested</th><th>Final due</th><th>Estimated total</th><th>Reason / decision</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($applications as $application)
                        <tr>
                            <td>{{ $application->product_name }}</td>
                            <td>{{ $application->amount }} {{ $activeTenant->currency }}</td>
                            <td>{{ $application->requested_due_date ?: '—' }}<small class="block muted">{{ $application->instalments }} {{ $application->payment_frequency ?? 'monthly' }} instalments</small></td>
                            <td>{{ $application->quoted_total ? \App\Domain\Support\Money::format($application->quoted_total).' '.$activeTenant->currency : '—' }}<small class="block muted">Interest {{ $application->quoted_interest ?? '—' }}</small></td>
                            <td>{{ $application->reason ?: '—' }}@if ($application->decision_reason)<small class="block muted">SACCO: {{ $application->decision_reason }}</small>@endif</td>
                            <td><span class="status status-{{ in_array($application->status, ['approved', 'disbursed'], true) ? 'active' : (in_array($application->status, ['rejected'], true) ? 'closed' : 'frozen') }}">{{ $application->status === 'disbursed' ? 'Loan given' : str($application->status)->replace('_', ' ')->title() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No loan applications are available.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </article>

        <article class="panel">
            <div class="panel-heading"><div><span class="eyebrow">LOANS</span><h2>Loan status</h2></div></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Loan</th><th>Status</th><th>Original total due</th><th>Paid to date</th><th>Remaining balance</th></tr></thead>
                    <tbody>
                    @forelse ($loans as $loan)
                        <tr>
                            <td><span class="mono">{{ $loan->loan_no }}</span><small class="block muted">Principal {{ $loan->principal }} {{ $activeTenant->currency }}</small></td>
                            <td><span class="status status-{{ $loan->status === 'active' ? 'active' : 'closed' }}">{{ $loan->status === 'active' ? 'Loan given · active' : ($loan->status === 'settled' ? 'Fully repaid' : str($loan->status)->replace('_', ' ')->title()) }}</span></td>
                            <td>{{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['total_due']) }} {{ $activeTenant->currency }}</td>
                            <td>{{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['total_paid']) }} {{ $activeTenant->currency }}</td>
                            <td><strong>{{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['outstanding']) }} {{ $activeTenant->currency }}</strong><small class="block muted">Principal {{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['principal_outstanding']) }} · interest {{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['interest_outstanding']) }}</small></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty-state">No loan records are available.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <p class="muted portal-footnote">The remaining balance includes recorded principal and scheduled interest not yet allocated to payments. Confirm the settlement amount with your SACCO before paying.</p>
        </article>
    </section>
    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">PAYMENT HISTORY</span><h2>Loan repayments</h2></div><a class="text-link" href="{{ route('portal.statement.full') }}">Full statement →</a></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Receipt reference</th><th>Loan</th><th>Amount received</th><th>Recorded by</th></tr></thead>
                <tbody>
                @forelse ($loanRepayments as $repayment)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($repayment->business_date)->format('d M Y') }}</td>
                        <td class="mono">{{ $repayment->reference }}</td>
                        <td class="mono">{{ $repayment->loan_no }}</td>
                        <td>{{ \App\Domain\Support\Money::format((string) $repayment->amount) }} {{ $activeTenant->currency }}</td>
                        <td>{{ $repayment->received_by ?: 'Unavailable' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">No loan repayments are recorded for your loans.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel portal-section">
        <div class="panel-heading"><div><span class="eyebrow">REPAYMENT PLAN</span><h2>Loan schedule</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Loan</th><th>Instalment</th><th>Due date</th><th>Total due</th><th>Paid</th><th>Remaining</th><th>Status</th></tr></thead>
                <tbody>
                @php($hasSchedules = false)
                @foreach ($loans as $loan)
                    @foreach ($schedules->get($loan->id, collect()) as $schedule)
                        @php($hasSchedules = true)
                        <tr>
                            <td class="mono">{{ $loan->loan_no }}</td>
                            <td>{{ $schedule->instalment_no }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($schedule->due_date)->format('d M Y') }}</td>
                            <td>{{ $schedule->total_due }} {{ $activeTenant->currency }}</td>
                            <td>{{ $schedule->total_paid }} {{ $activeTenant->currency }}</td>
                            <td>{{ $schedule->remaining }} {{ $activeTenant->currency }}</td>
                            <td>
                                @if ($schedule->remaining === '0.00')
                                    <span class="status status-active">Paid</span>
                                @elseif ($schedule->due_date < now()->toDateString())
                                    <span class="status status-frozen">Past due date</span>
                                @else
                                    <span class="status status-active">Upcoming</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
                @unless ($hasSchedules)
                    <tr><td colspan="7" class="empty-state">No loan repayment schedule is available.</td></tr>
                @endunless
                </tbody>
            </table>
        </div>
        <p class="muted portal-footnote">Schedule information is based on recorded entries, not a settlement quote. A date marked past due is not an official arrears determination.</p>
    </section>
    @endif

    <section class="notice-card portal-notice">
        <strong>Need help?</strong>
        <p>For corrections, official statements, or questions about a transaction, contact your SACCO office through its approved channels.</p>
    </section>
@endsection
