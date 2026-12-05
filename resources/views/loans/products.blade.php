@extends('layouts.app')

@section('title', 'Loan products')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">LOAN SETTINGS</span>
            <h1>Loan products</h1>
            <p class="muted">Set SACCO-approved rates and limits. Each change creates a version; existing requests keep the terms they were quoted with.</p>
        </div>
        <a class="text-link" href="{{ route('loan-applications.index') }}">Open loan requisitions →</a>
    </div>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">TERMS</span><h2>Create or revise a product</h2></div></div>
        <form method="post" action="{{ route('loan-products.store') }}" class="form-grid">
            @csrf
            <label>Product
                <select name="product_id">
                    <option value="">Create a new product</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>Revise: {{ $product->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>New product name <span class="muted">(required for a new product)</span><input name="name" value="{{ old('name') }}" maxlength="120"></label>
            <label class="form-span">Member-facing description <textarea name="description" rows="2" maxlength="1000">{{ old('description') }}</textarea></label>
            <label>Minimum amount ({{ $activeTenant->currency }})<input name="min_amount" inputmode="decimal" value="{{ old('min_amount') }}" required></label>
            <label>Maximum amount ({{ $activeTenant->currency }})<input name="max_amount" inputmode="decimal" value="{{ old('max_amount') }}" required></label>
            <label>Annual penalty rate (%)<input name="annual_penalty_rate_percent" inputmode="decimal" value="{{ old('annual_penalty_rate_percent') }}"><small class="muted">Optional published term. Penalties are not automatically charged by this setting.</small></label>
            <label>Compulsory guarantors<input type="number" name="compulsory_guarantors" min="0" max="65535" value="{{ old('compulsory_guarantors') }}"><small class="muted">Leave blank if this requirement is not set.</small></label>
            <label>Requires CRB
                <select name="requires_crb">
                    <option value="" @selected(old('requires_crb', '') === '')>Not configured</option>
                    <option value="1" @selected((string) old('requires_crb', '') === '1')>Yes</option>
                    <option value="0" @selected((string) old('requires_crb', '') === '0' && old('requires_crb', '') !== '')>No</option>
                </select>
            </label>
            <label>Disburse to phone
                <select name="disburse_to_phone">
                    <option value="" @selected(old('disburse_to_phone', '') === '')>Not configured</option>
                    <option value="1" @selected((string) old('disburse_to_phone', '') === '1')>Yes</option>
                    <option value="0" @selected((string) old('disburse_to_phone', '') === '0' && old('disburse_to_phone', '') !== '')>No</option>
                </select>
                <small class="muted">This describes the product; it does not initiate a mobile-money payment.</small>
            </label>
            <label>Rate configuration
                <select name="rate_mode" required>
                    <option value="annual_rate" @selected(old('rate_mode', 'annual_rate') === 'annual_rate')>Enter approved rate</option>
                    <option value="target_payment" @selected(old('rate_mode') === 'target_payment')>Derive rate from target repayment</option>
                </select>
            </label>
            <label>Interest rate (%)<input name="annual_rate_percent" inputmode="decimal" value="{{ old('annual_rate_percent') }}"><small class="muted">For direct rate entry, use the unit selected here.</small></label>
            <label>Rate period
                <select name="rate_period">
                    <option value="annual" @selected(old('rate_period', 'annual') === 'annual')>Per year / annum</option>
                    <option value="monthly" @selected(old('rate_period') === 'monthly')>Per month</option>
                    <option value="weekly" @selected(old('rate_period') === 'weekly')>Per week</option>
                    <option value="daily" @selected(old('rate_period') === 'daily')>Per day</option>
                </select>
            </label>
            <label>Interest method
                <select name="interest_method" required>
                    <option value="flat" @selected(old('interest_method') === 'flat')>Flat</option>
                    <option value="reducing" @selected(old('interest_method') === 'reducing')>Reducing balance</option>
                </select>
            </label>
            <label>Repayment frequency
                <select name="payment_frequency" required>
                    <option value="daily" @selected(old('payment_frequency') === 'daily')>Daily</option>
                    <option value="weekly" @selected(old('payment_frequency') === 'weekly')>Weekly</option>
                    <option value="monthly" @selected(old('payment_frequency', 'monthly') === 'monthly')>Monthly</option>
                </select>
            </label>
            <label>Maximum instalments<input type="number" name="max_instalments" min="1" max="3650" value="{{ old('max_instalments', 12) }}" required></label>
            <label>Expected payoff date<input type="date" name="expected_repayment_date" min="{{ now()->addDay()->toDateString() }}" value="{{ old('expected_repayment_date') }}" required><small class="muted">This fixed calendar date is shared by all borrowers using this product version. Revise the terms before the date passes.</small></label>
            <label>Pricing example principal ({{ $activeTenant->currency }})<input name="pricing_principal" inputmode="decimal" value="{{ old('pricing_principal') }}"><small class="muted">Required when deriving a rate from a target repayment.</small></label>
            <label>Target repayment per period ({{ $activeTenant->currency }})<input name="target_payment_amount" inputmode="decimal" value="{{ old('target_payment_amount') }}"><small class="muted">Use a daily, weekly, or monthly amount matching repayment frequency.</small></label>
            <label>Pricing example term<input type="number" name="pricing_instalments" min="1" max="3650" value="{{ old('pricing_instalments') }}"><small class="muted">Number of payments used to solve the equivalent annual reducing-balance rate.</small></label>
            <label>Terms effective from<input type="date" name="effective_from" value="{{ old('effective_from', now()->toDateString()) }}" required></label>
            <p class="form-span muted">Disbursement is processed manually by SACCO staff. This portal does not send out loan funds.</p>
            <div class="form-actions"><button class="button button-primary" type="submit">Save approved terms</button></div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">CURRENT PRODUCTS</span><h2>Loan offers</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Product</th><th>Status</th><th>Amount range</th><th>Annual rate</th><th>Method</th><th>Term</th><th>Member-facing details</th><th>Expected payoff date</th><th>Target example</th><th>Version</th><th></th></tr></thead>
                <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td>{{ $product->name }}</td>
                        <td><span class="status status-{{ $product->is_active && (! $product->expected_repayment_date || $product->expected_repayment_date > today()->toDateString()) ? 'active' : 'closed' }}">{{ ! $product->is_active ? 'Paused' : (($product->expected_repayment_date && $product->expected_repayment_date <= today()->toDateString()) ? 'Expired - revise terms' : 'Available') }}</span></td>
                        <td>{{ $product->min_amount ?? '—' }}–{{ $product->max_amount ?? '—' }} {{ $activeTenant->currency }}</td>
                        <td>{{ $product->annual_rate_percent ?? '—' }}%</td>
                        <td>{{ $product->interest_method ? str($product->interest_method)->replace('_', ' ')->title() : 'No terms yet' }}</td>
                        <td>{{ $product->max_instalments ? $product->max_instalments.' '.($product->payment_frequency ?? 'monthly').' payments' : '—' }}</td>
                        <td>
                            {{ $product->description ?: 'No description' }}
                            <small class="block">Penalty {{ $product->annual_penalty_rate_percent !== null ? $product->annual_penalty_rate_percent.'%' : 'not configured' }}</small>
                            <small class="block">{{ $product->compulsory_guarantors !== null ? $product->compulsory_guarantors.' compulsory guarantors' : 'Guarantors not configured' }}</small>
                            <small class="block">CRB {{ is_null($product->requires_crb) ? 'not configured' : ($product->requires_crb ? 'required' : 'not required') }} · Phone {{ is_null($product->disburse_to_phone) ? 'not configured' : ($product->disburse_to_phone ? 'yes' : 'no') }}</small>
                        </td>
                        <td>{{ $product->expected_repayment_date ? \Illuminate\Support\Carbon::parse($product->expected_repayment_date)->format('d M Y') : '—' }}</td>
                        <td>{{ $product->target_payment_amount ? $product->target_payment_amount.' / '.($product->payment_frequency ?? 'monthly').' on '.$product->pricing_principal : 'Direct annual rate' }}</td>
                        <td>{{ $product->version ? 'v'.$product->version : '—' }}</td>
                        <td>
                            <form method="post" action="{{ route('loan-products.status', $product->id) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $product->is_active ? 0 : 1 }}">
                                <button class="button button-quiet" type="submit">{{ $product->is_active ? 'Pause' : 'Activate' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="empty-state">No loan products have been configured. Add SACCO-approved terms to offer member loan requests.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
