@extends('layouts.app')

@section('title', 'Password & security')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">ACCOUNT SECURITY</span><h1>{{ auth()->user()->role === 'member' ? 'Update your PIN' : 'Update your password' }}</h1><p class="muted">Credential changes are recorded without storing the credential in the audit trail.</p></div>
    </div>
    <section class="form-card">
        <form method="post" action="{{ route('account.security.update') }}" class="form-stack">
            @csrf
            @if (auth()->user()->role === 'member')
                <label>Current six-digit PIN<input type="password" name="current_pin" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="current-password" required></label>
                <label>New six-digit PIN<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="new-password" required><small class="muted">Avoid repeated digits, sequences, and digits from your member number.</small></label>
                <label>Confirm new PIN<input type="password" name="pin_confirmation" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="new-password" required></label>
                <div class="form-actions"><button class="button button-primary" type="submit">Update PIN</button></div>
            @else
                <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
                <label>New password<input type="password" name="password" minlength="12" autocomplete="new-password" required><small class="muted">Use at least 12 characters.</small></label>
                <label>Confirm new password<input type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required></label>
                <div class="form-actions"><button class="button button-primary" type="submit">Update password</button></div>
            @endif
        </form>
    </section>
@endsection
