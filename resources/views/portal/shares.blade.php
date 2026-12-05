@extends('layouts.app')

@section('title', 'Buy shares')

@section('content')
    <div class="page-heading member-subheading">
        <div><span class="eyebrow">MEMBER SHARES</span><h1>Buy shares</h1><p class="muted">{{ $member->full_name }} · <span class="mono">{{ $member->member_no }}</span></p></div>
        <a class="text-link" href="{{ route('portal.home') }}">← Home</a>
    </div>
    <section class="member-share-balance">
        <div><small>SHARE CAPITAL</small><strong>{{ \App\Domain\Support\Money::format((string) ($shareAccount->balance ?? '0.00')) }} {{ $activeTenant->currency }}</strong></div>
        <div><small>SHARES HELD</small><strong>{{ number_format((int) ($shareAccount->units ?? 0)) }}</strong></div>
    </section>

    @if (! $sharePrice)
        <div class="member-share-empty">
            <strong>Share purchases are not available yet.</strong>
            <p>The SACCO administrator has not configured the share price. Contact your SACCO office for details.</p>
        </div>
    @elseif ($member->status !== 'active')
        <div class="member-share-empty">
            <strong>Your membership is {{ $member->status }}.</strong>
            <p>Share purchases require active membership. Contact your SACCO office if your status needs review.</p>
        </div>
    @else
        <section class="member-share-card">
            <div class="member-share-card-heading"><span class="eyebrow">PURCHASE REQUEST</span><h2>Choose your shares</h2></div>
            <form method="post" action="{{ route('portal.shares.store') }}" class="form-stack" id="share-purchase-form">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <div class="member-share-price"><span>Cost per share</span><strong>{{ \App\Domain\Support\Money::format((string) $sharePrice) }} {{ $activeTenant->currency }}</strong></div>
                <label>Number of shares
                    <input type="number" name="units" id="share-units" inputmode="numeric" min="1" max="1000" step="1" value="{{ old('units', 1) }}" required>
                </label>
                <div class="member-share-total"><span>Total cost</span><strong id="share-total" aria-live="polite">{{ \App\Domain\Support\Money::format((string) $sharePrice) }} {{ $activeTenant->currency }}</strong></div>
                <fieldset class="member-payment-method">
                    <legend>Payment method</legend>
                    <label><input type="radio" name="payment_method" value="mobile_money" @checked(old('payment_method', 'mobile_money') === 'mobile_money') required><span>Mobile money</span></label>
                    <label><input type="radio" name="payment_method" value="savings" @checked(old('payment_method') === 'savings')><span>Savings</span></label>
                </fieldset>
                <div class="member-payment-fields" id="mobile-money-fields">
                    <label>Mobile-money transaction reference
                        <input name="payment_reference" value="{{ old('payment_reference') }}" maxlength="120" autocomplete="off" placeholder="Enter the receipt/reference from your provider">
                    </label>
                    <small>Mobile-money payment is not initiated in this app. Pay only through an SACCO-approved channel. Staff must verify the reference before any shares are posted.</small>
                </div>
                <div class="member-payment-fields" id="savings-fields" hidden>
                    @if ($accounts->isNotEmpty())
                        <label>Pay from your savings account
                            <select name="savings_account_id">
                                <option value="">Choose account</option>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}" @selected(old('savings_account_id') == $account->id)>{{ $account->account_no }} · {{ \App\Domain\Support\Money::format((string) $account->balance) }} {{ $activeTenant->currency }}</option>
                                @endforeach
                            </select>
                        </label>
                        <small>Your savings are only debited if staff verifies and posts this request. The balance is rechecked at posting.</small>
                    @else
                        <p>You do not have an active savings account available for this payment method.</p>
                    @endif
                </div>
                <button class="button button-primary button-wide" type="submit">Submit purchase request</button>
                <p class="member-share-warning">This is a request, not a payment confirmation. No mobile-money charge or savings debit happens now. Shares are credited only after staff verifies payment and posts the ledger transaction.</p>
            </form>
        </section>
    @endif

    <section class="member-share-history">
        <div class="panel-heading"><div><span class="eyebrow">SHARE ACTIVITY</span><h2>Your purchase requests</h2></div></div>
        @forelse ($requests as $purchase)
            <article class="member-request-row">
                <span class="member-request-icon" aria-hidden="true">{{ $purchase->status === 'posted' ? '✓' : '↻' }}</span>
                <span class="member-request-details"><strong>{{ number_format($purchase->units) }} {{ \Illuminate\Support\Str::plural('share', $purchase->units) }}</strong><small>{{ \Illuminate\Support\Carbon::parse($purchase->created_at)->format('d M Y') }} · {{ str($purchase->status)->title() }}</small></span>
                <strong>{{ \App\Domain\Support\Money::format($purchase->total_amount) }} {{ $activeTenant->currency }}</strong>
            </article>
        @empty
            <p class="member-share-muted">You have no share purchase requests.</p>
        @endforelse
    </section>

    <script>
        (function () {
            const units = document.getElementById('share-units');
            const total = document.getElementById('share-total');
            const mobileFields = document.getElementById('mobile-money-fields');
            const savingsFields = document.getElementById('savings-fields');
            const price = Number(@json((string) ($sharePrice ?? '0')));
            if (!units || !total) return;
            const update = function () {
                const count = Math.max(0, Math.min(1000, Number.parseInt(units.value || '0', 10) || 0));
                total.textContent = new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                    .format(price * count) + ' {{ $activeTenant->currency }}';
                const selected = document.querySelector('input[name="payment_method"]:checked');
                const isSavings = selected && selected.value === 'savings';
                mobileFields.hidden = Boolean(isSavings);
                savingsFields.hidden = !isSavings;
                mobileFields.querySelector('input').required = !isSavings;
                const savingsSelect = savingsFields.querySelector('select');
                if (savingsSelect) savingsSelect.required = Boolean(isSavings);
            };
            units.addEventListener('input', update);
            document.querySelectorAll('input[name="payment_method"]').forEach(function (input) {
                input.addEventListener('change', update);
            });
            update();
        }());
    </script>
@endsection
