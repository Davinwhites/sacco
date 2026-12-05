@extends('layouts.app')

@section('title', 'Verify sign-in')

@section('content')
    <section class="auth-wrap auth-wrap-single">
        <div class="auth-card">
            <span class="eyebrow">NEW DEVICE VERIFICATION</span>
            <h1>Check your email</h1>
            <p class="muted">Enter the six-digit code sent to your verified email address{{ $emailHint ? ' '.$emailHint : '' }}. It expires in five minutes.</p>
            <form method="post" action="{{ route('member.login-code.verify') }}" class="form-stack">
                @csrf
                <label>Verification code
                    <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="one-time-code" required autofocus>
                </label>
                <button class="button button-primary button-wide" type="submit">Verify and sign in</button>
            </form>
            <form method="post" action="{{ route('member.login-code.resend') }}" class="form-actions">
                @csrf
                <button class="button button-quiet" type="submit">Send a new code</button>
                <a class="text-link" href="{{ route('home') }}">Cancel sign-in</a>
            </form>
            <p class="fine-print">Only enter this code on the SACCO sign-in page. SACCO staff will never ask you to share it.</p>
        </div>
    </section>
@endsection
