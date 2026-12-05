@extends('layouts.app')

@section('title', 'Set up member PIN')

@section('content')
    <section class="auth-wrap auth-wrap-single">
        <div class="auth-card">
            <span class="eyebrow">FIRST-TIME MEMBER ACCESS</span>
            <h1>Create your PIN</h1>
            <p class="muted">Create a private six-digit PIN for your member account at {{ $tenantCode }}.</p>
            <p><strong>{{ $email }}</strong></p>
            <form method="post" action="{{ route('member.setup.store', ['token' => $token]) }}" class="form-stack">
                @csrf
                <label>Six-digit PIN<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="new-password" required autofocus></label>
                <label>Confirm PIN<input type="password" name="pin_confirmation" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="new-password" required></label>
                <button class="button button-primary button-wide" type="submit">Set my PIN</button>
            </form>
            <p class="fine-print">Avoid repeated or sequential digits and numbers from your member number. This setup link expires after 48 hours and works once. Never share your PIN or verification codes.</p>
        </div>
    </section>
@endsection
