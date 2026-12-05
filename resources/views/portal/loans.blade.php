@extends('layouts.app')

@section('title', 'Loans')

@section('content')
    <div class="page-heading member-subheading">
        <div><span class="eyebrow">MEMBER LOANS</span><h1>Loan products</h1><p class="muted">{{ $member->full_name }} · <span class="mono">{{ $member->member_no }}</span></p></div>
        <a class="text-link" href="{{ route('portal.home') }}">← Home</a>
    </div>
    @if ($canViewLoans)
        <section class="member-loan-products" aria-labelledby="loan-products-title">
            <div class="member-loan-products-heading">
                <div><span class="eyebrow">AVAILABLE FROM YOUR SACCO</span><h2 id="loan-products-title">Choose a loan product</h2></div>
                <span class="member-loan-products-icon" aria-hidden="true">▣</span>
            </div>
            @if ($member->status !== 'active')
                <div class="member-share-empty"><strong>Loan products are unavailable.</strong><p>Loan applications require active membership. Contact your SACCO office for assistance.</p></div>
            @elseif ($loanProducts->isEmpty())
                <div class="member-share-empty"><strong>No loan products are available.</strong><p>There are no active products published for your membership at this time.</p></div>
            @else
                <div class="member-loan-product-list">
                    @foreach ($loanProducts as $product)
                        <article class="member-loan-product">
                            <header class="member-loan-product-heading">
                                <span class="member-loan-product-icon" aria-hidden="true">▰</span>
                                <div>
                                    <span class="eyebrow">LOAN PRODUCT</span>
                                    <h3>{{ $product->name }}</h3>
                                    <p>{{ $product->description ?: 'No description provided.' }}</p>
                                </div>
                            </header>
                            <dl class="member-loan-product-terms">
                                <div class="member-loan-product-amount">
                                    <dt>Maximum loan amount</dt>
                                    <dd>{{ \App\Domain\Support\Money::format((string) $product->max_amount) }} {{ $activeTenant->currency }}</dd>
                                </div>
                                <div class="member-loan-product-rate">
                                    <dt>Annual interest rate</dt>
                                    <dd>{{ number_format((float) $product->annual_rate_percent, 2) }}%</dd>
                                </div>
                                <div class="member-loan-product-rate">
                                    <dt>Annual penalty rate</dt>
                                    <dd>{{ $product->annual_penalty_rate_percent !== null ? number_format((float) $product->annual_penalty_rate_percent, 2).'%' : 'Not configured' }}</dd>
                                </div>
                                <div>
                                    <dt>Minimum loan amount</dt>
                                    <dd>{{ \App\Domain\Support\Money::format((string) $product->min_amount) }} {{ $activeTenant->currency }}</dd>
                                </div>
                                <div>
                                    <dt>Maximum loan period</dt>
                                    <dd>{{ $product->max_instalments }} {{ $product->payment_frequency }} instalments</dd>
                                </div>
                                <div>
                                    <dt>Interest method</dt>
                                    <dd>{{ ucfirst($product->interest_method) }}</dd>
                                </div>
                                <div>
                                    <dt>Compulsory guarantors</dt>
                                    <dd>{{ $product->compulsory_guarantors ?? 'Not configured' }}</dd>
                                </div>
                                <div>
                                    <dt>Requires CRB</dt>
                                    <dd>{{ is_null($product->requires_crb) ? 'Not configured' : ($product->requires_crb ? 'Yes' : 'No') }}</dd>
                                </div>
                                <div>
                                    <dt>Disburse to phone</dt>
                                    <dd>{{ is_null($product->disburse_to_phone) ? 'Not configured' : ($product->disburse_to_phone ? 'Yes' : 'No') }}</dd>
                                </div>
                                <div>
                                    <dt>Disbursement</dt>
                                    <dd>Manual</dd>
                                </div>
                                @if ($product->expected_repayment_date)
                                    <div>
                                        <dt>Expected final repayment</dt>
                                        <dd>{{ \Illuminate\Support\Carbon::parse($product->expected_repayment_date)->format('d M Y') }}</dd>
                                    </div>
                                @endif
                            </dl>
                            <a class="button button-quiet member-loan-product-apply" href="#loan-apply" data-loan-product-id="{{ $product->product_id }}">Apply for this loan</a>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
    <nav class="member-loan-services" aria-label="Loan services">
        <a href="#loan-apply"><span class="loan-service-icon">＋</span><strong>Apply</strong><small>New loan application</small></a>
        <a href="#active-loans"><span class="loan-service-icon loan-service-gold">▤</span><strong>Outstanding</strong><small>View active loans</small></a>
        <a href="#applications"><span class="loan-service-icon loan-service-green">✓</span><strong>Applications</strong><small>Track your requests</small></a>
    </nav>

    @if (! $canViewLoans)
        <div class="member-share-empty"><strong>Loan services are unavailable.</strong><p>Contact your SACCO office for assistance.</p></div>
    @else
        <section class="member-loan-card" id="loan-apply">
            <div class="panel-heading"><div><span class="eyebrow">BORROWING</span><h2>Apply for a loan</h2><p class="muted">Review the estimate before submitting. All requests are subject to SACCO review.</p></div></div>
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
                                <option value="{{ $product->product_id }}" data-expected-date="{{ $product->expected_repayment_date }}" @selected(old('product_id') == $product->product_id)>{{ $product->name }} · {{ $product->annual_rate_percent }}% annual · {{ $product->payment_frequency }} · max {{ \App\Domain\Support\Money::format((string) $product->max_amount) }} {{ $activeTenant->currency }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Amount requested ({{ $activeTenant->currency }})<input name="amount" inputmode="decimal" value="{{ old('amount') }}" required></label>
                    <label>Expected final repayment date<input id="loan-due-date" type="date" name="due_date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('due_date') }}"><small id="loan-due-date-help" class="muted">The product terms set the payoff date when applicable.</small></label>
                    <label class="form-span">Reason for the loan<textarea name="reason" rows="3" minlength="10" maxlength="1000" required>{{ old('reason') }}</textarea></label>
                    <div class="form-actions"><button class="button button-primary" type="submit">Calculate repayment estimate</button></div>
                </form>
            @endif
        </section>

        <section class="member-loan-card" id="active-loans">
            <div class="panel-heading"><div><span class="eyebrow">OUTSTANDING</span><h2>Your loans</h2></div></div>
            @forelse ($loans as $loan)
                <article class="member-loan-row">
                    <span><small>{{ $loan->loan_no }} · {{ $loan->status === 'active' ? 'Active' : str($loan->status)->title() }}</small><strong>{{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['outstanding']) }} {{ $activeTenant->currency }}</strong><small>Remaining · principal {{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['principal_outstanding']) }} · interest {{ \App\Domain\Support\Money::format($loanSummaries[$loan->id]['interest_outstanding']) }}</small></span>
                    <span class="loan-service-icon loan-service-gold" aria-hidden="true">▤</span>
                </article>
            @empty
                <p class="member-share-muted">You have no current loan records.</p>
            @endforelse
            <p class="member-share-warning">Recorded balance is not a settlement quote. Confirm any payoff amount with the SACCO before paying.</p>
        </section>

        <section class="member-loan-card" id="applications">
            <div class="panel-heading"><div><span class="eyebrow">APPLICATIONS</span><h2>Application status</h2></div></div>
            @forelse ($applications as $application)
                <article class="member-loan-row">
                    <span><small>{{ $application->product_name }} · {{ $application->requested_due_date ?: 'Payoff date pending' }}</small><strong>{{ \App\Domain\Support\Money::format($application->amount) }} {{ $activeTenant->currency }}</strong><small>{{ str($application->status)->replace('_', ' ')->title() }} @if($application->decision_reason) · {{ $application->decision_reason }}@endif</small></span>
                    <span class="status status-{{ in_array($application->status, ['approved', 'disbursed'], true) ? 'active' : (in_array($application->status, ['rejected'], true) ? 'closed' : 'frozen') }}">{{ $application->status === 'disbursed' ? 'Loan given' : str($application->status)->replace('_', ' ')->title() }}</span>
                </article>
            @empty
                <p class="member-share-muted">You have no loan applications.</p>
            @endforelse
        </section>

        <section class="member-loan-card">
            <div class="panel-heading"><div><span class="eyebrow">REPAYMENT SCHEDULE</span><h2>Upcoming instalments</h2></div></div>
            @php($hasSchedules = false)
            @foreach ($loans as $loan)
                @foreach ($schedules->get($loan->id, collect()) as $schedule)
                    @php($hasSchedules = true)
                    <article class="member-loan-row">
                        <span><small>{{ $loan->loan_no }} · Instalment {{ $schedule->instalment_no }} · {{ \Illuminate\Support\Carbon::parse($schedule->due_date)->format('d M Y') }}</small><strong>{{ $schedule->remaining }} {{ $activeTenant->currency }}</strong><small>{{ $schedule->remaining === '0.00' ? 'Paid' : ($schedule->due_date < now()->toDateString() ? 'Past due date' : 'Due') }}</small></span>
                    </article>
                @endforeach
            @endforeach
            @unless ($hasSchedules)<p class="member-share-muted">No repayment schedule is available.</p>@endunless
        </section>

        <section class="member-loan-card">
            <div class="panel-heading"><div><span class="eyebrow">PAYMENT HISTORY</span><h2>Recent loan repayments</h2></div><a class="text-link" href="{{ route('portal.statement.full') }}">Full statement →</a></div>
            @forelse ($loanRepayments as $repayment)
                <article class="member-loan-row">
                    <span><small>{{ \Illuminate\Support\Carbon::parse($repayment->business_date)->format('d M Y') }} · {{ $repayment->loan_no }}</small><strong>{{ \App\Domain\Support\Money::format((string) $repayment->amount) }} {{ $activeTenant->currency }}</strong><small>Receipt {{ $repayment->reference }}</small></span>
                </article>
            @empty
                <p class="member-share-muted">No loan repayments have been recorded.</p>
            @endforelse
        </section>
    @endif

    <script>
        (function () {
            const product = document.querySelector('select[name="product_id"]');
            const dueDate = document.getElementById('loan-due-date');
            const help = document.getElementById('loan-due-date-help');
            if (!product || !dueDate || !help) return;
            const update = function () {
                const expected = product.selectedOptions[0]?.dataset.expectedDate || '';
                dueDate.readOnly = Boolean(expected);
                dueDate.required = !expected;
                if (expected) dueDate.value = expected;
                help.textContent = expected ? 'This product has a fixed payoff date set by the SACCO.' : 'Choose your expected final repayment date.';
            };
            product.addEventListener('change', update);
            document.querySelectorAll('[data-loan-product-id]').forEach(function (link) {
                link.addEventListener('click', function () {
                    product.value = link.dataset.loanProductId;
                    update();
                });
            });
            update();
        }());
    </script>
@endsection
