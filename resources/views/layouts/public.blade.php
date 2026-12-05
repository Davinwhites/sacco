<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description', config('sacco.public.name').' member information and online services.')">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('sacco.public.name')) · {{ config('sacco.public.name') }}</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
    @include('partials.pwa-head')
</head>
<body class="public-site">
    <header class="public-header">
        <a class="public-brand" href="{{ route('home') }}">
            <img class="brand-logo" src="{{ asset('images/awoye-logo.jpeg') }}" alt="">
            <span>{{ config('sacco.public.name') }}<small>Member services</small></span>
        </a>
        <nav class="public-nav" aria-label="Public navigation">
            <a href="{{ route('home') }}#about">About</a>
            <a href="{{ route('home') }}#services">Services</a>
            <a href="{{ route('privacy') }}">Privacy</a>
            <a class="button button-primary" href="{{ route('home') }}#member-login">Member sign in</a>
        </nav>
    </header>
    <main>
        @if (session('status'))
            <div class="public-alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="public-alert alert-error" role="alert">
                <strong>Please review the following:</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
    <footer class="public-footer">
        <div>
            <a class="public-brand" href="{{ route('home') }}">
                <img class="brand-logo" src="{{ asset('images/awoye-logo.jpeg') }}" alt="">
                <span>{{ config('sacco.public.name') }}<small>Member services</small></span>
            </a>
            <p>{{ config('sacco.public.tagline') }}</p>
            <small>Contact and policy placeholders must be replaced with SACCO-approved details before public launch.</small>
        </div>
        <nav aria-label="Footer navigation">
            <a href="{{ route('privacy') }}">Privacy notice</a>
            <a href="{{ route('terms') }}">Website terms</a>
            <a href="{{ route('home') }}#contact">Contact</a>
            <a class="staff-login-link" href="{{ route('system-admin.login') }}">System administrator sign in</a>
            <a class="staff-login-link" href="{{ route('staff.login') }}">Staff sign in</a>
        </nav>
        <p class="public-copyright">© {{ now()->year }} {{ config('sacco.public.name') }} · Online member information</p>
    </footer>
</body>
</html>
