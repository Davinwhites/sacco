@extends('layouts.app')

@section('title', 'Platform administrator sign in')

@section('content')
    <section class="auth-wrap auth-wrap-single">
        <div class="auth-card">
            <span class="eyebrow">PLATFORM ADMINISTRATION</span>
            <h1>Platform sign in</h1>
            <p class="muted">Manage SACCO organizations. Tenant member and staff accounts cannot access this area.</p>
            <form method="post" action="{{ route('platform.login.submit') }}" class="form-stack">
                @csrf
                <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
                <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
                <button class="button button-primary button-wide" type="submit">Sign in</button>
            </form>
        </div>
    </section>
@endsection
