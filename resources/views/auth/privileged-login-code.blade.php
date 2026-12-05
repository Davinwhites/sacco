@extends('layouts.app')

@section('title', 'Verify staff sign-in')

@section('content')
    <section class="auth-wrap auth-wrap-single">
        <div class="auth-card">
            <span class="eyebrow">STAFF SIGN-IN SECURITY</span>
            <h1>Check your email</h1>
            <p class="muted">Enter the six-digit verification code sent to your staff email address{{ $emailHint ? ' '.$emailHint : '' }}. It expires in five minutes.</p>
            <form method="post" action="{{ route('privileged.login-code.verify') }}" class="form-stack">
                @csrf
                <label>Verification code
                    <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="one-time-code" required autofocus>
                </label>
                <button class="button button-primary button-wide" type="submit">Verify and sign in</button>
            </form>
            <form method="post" action="{{ route('privileged.login-code.resend') }}" class="form-actions">
                @csrf
                <button class="button button-quiet" type="submit">Send a new code</button>
            </form>
            <form method="post" action="{{ route('privileged.login-code.cancel') }}">
                @csrf
                <button class="text-link" type="submit">Cancel sign-in</button>
            </form>
            <p class="fine-print">Only enter this code on the SACCO sign-in page. Staff should never share verification codes.</p>
        </div>
    </section>
@endsection
