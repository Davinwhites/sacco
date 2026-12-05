@extends('layouts.app')

@section('title', 'Reset password')

@section('content')
    <section class="auth-wrap auth-wrap-single">
        <div class="auth-card">
            <span class="eyebrow">ACCOUNT RECOVERY</span>
            <h1>Reset your password</h1>
            <p class="muted">Enter your account email address and we will send a reset link if the account can receive mail.</p>
            <form method="post" action="{{ route('password.email') }}" class="form-stack">
                @csrf
                <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus></label>
                <button class="button button-primary button-wide" type="submit">Send reset link</button>
            </form>
            <a class="text-link" href="{{ route('home') }}#member-login">Back to member sign in</a>
            <p class="fine-print">Staff can return to the separate <a href="{{ route('staff.login') }}">staff sign-in page</a>.</p>
        </div>
    </section>
@endsection
