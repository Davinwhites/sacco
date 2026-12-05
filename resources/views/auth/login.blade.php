@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    <section class="auth-wrap">
        <div class="auth-card">
            <span class="eyebrow">STAFF PORTAL</span>
            <h1>Welcome back</h1>
            <p class="muted">Sign in with your organization code and individual staff account.</p>
            <form method="post" action="{{ route('staff.login.submit') }}" class="form-stack">
                @csrf
                <label>SACCO organization code<input name="tenant_code" value="{{ old('tenant_code') }}" maxlength="24" autocomplete="organization" required></label>
                <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
                <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
                <label class="check-row"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
                <button class="button button-primary button-wide" type="submit">Sign in</button>
            </form>
            <a class="text-link" href="{{ route('password.request') }}">Forgot your password?</a>
            <p class="fine-print">Accounts are created by an administrator. There is no public registration.</p>
        </div>
        <aside class="auth-note">
            <span class="note-icon">✳</span>
            <h2>Every entry matters.</h2>
            <p>Use your own account and follow the approved review process. Posted transactions are recorded in the ledger and audit trail.</p>
        </aside>
    </section>
    <p class="public-back-link"><a class="text-link" href="{{ route('system-admin.login') }}">SACCO system administrator sign in</a></p>
    <p class="public-back-link"><a class="text-link" href="{{ route('platform.login') }}">Platform administrator sign in</a></p>
    <p class="public-back-link"><a class="text-link" href="{{ route('home') }}">← Back to {{ config('sacco.public.name') }} home</a></p>
@endsection
