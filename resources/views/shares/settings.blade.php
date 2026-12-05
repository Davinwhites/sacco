@extends('layouts.app')

@section('title', 'Share settings')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">SACCO SETTINGS</span><h1>Share price</h1><p class="muted">Set the amount per share and the approved share-capital liability account used for postings.</p></div>
        <a class="button button-quiet" href="{{ route('shares.purchases.index') }}">Review purchase requests</a>
    </div>
    <section class="form-card">
        <form method="post" action="{{ route('shares.settings.update') }}" class="form-grid">
            @csrf
            @method('PATCH')
            <label>Price per share ({{ $activeTenant->currency }})
                <input name="share_price" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" min="0.01" step="0.01" value="{{ old('share_price', $tenant->share_price) }}" required>
                <small class="muted">New requests use the current price. Existing pending requests retain their quoted price.</small>
            </label>
            <label>Share-capital liability account
                <select name="share_capital_account_code" required>
                    <option value="">Select an approved liability account</option>
                    @foreach ($liabilityAccounts as $account)
                        <option value="{{ $account->code }}" @selected(old('share_capital_account_code', $tenant->share_capital_account_code) === $account->code)>{{ $account->code }} · {{ $account->name }}</option>
                    @endforeach
                </select>
                <small class="muted">Have your accountant verify this mapping before posting real transactions.</small>
            </label>
            <div class="form-actions"><button class="button button-primary" type="submit">Save share settings</button></div>
        </form>
    </section>
    <div class="notice-card portal-notice">
        <strong>Payment checks remain manual.</strong>
        <p>No mobile-money gateway is connected. Members can submit a payment reference for staff verification, or request a savings-funded purchase that is debited only when staff posts it.</p>
    </div>
@endsection
