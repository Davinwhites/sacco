@extends('layouts.app')

@section('title', 'System administrator sign in')

@section('content')
    <section class="auth-wrap auth-wrap-single">
        <div class="auth-card">
            <span class="eyebrow">SACCO SYSTEM ADMINISTRATION</span>
            <h1>System administrator sign in</h1>
            <p class="muted">Use your SACCO organization code and administrator account to manage member records, reports, and staff access.</p>
            <form method="post" action="{{ route('system-admin.login.submit') }}" class="form-stack">
                @csrf
                <label>SACCO organization code<input name="tenant_code" value="{{ old('tenant_code') }}" maxlength="24" autocomplete="organization" required></label>
                <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
                <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
                <label class="check-row"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
                <button class="button button-primary button-wide" type="submit">Sign in to administration</button>
            </form>
            <a class="text-link" href="{{ route('password.request') }}">Forgot your password?</a>
            <p class="fine-print">Platform organization provisioning uses a separate sign-in.</p>
        </div>
    </section>
    <p class="public-back-link"><a class="text-link" href="{{ route('staff.login') }}">Staff sign in</a></p>
    <p class="public-back-link"><a class="text-link" href="{{ route('home') }}">← Back to {{ config('sacco.public.name') }} home</a></p>
@endsection
