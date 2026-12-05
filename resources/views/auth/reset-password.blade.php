@extends('layouts.app')

@section('title', $isMemberPin ? 'Choose a new PIN' : 'Choose a new password')

@section('content')
    <section class="auth-wrap auth-wrap-single">
        <div class="auth-card">
            <span class="eyebrow">ACCOUNT RECOVERY</span>
            <h1>{{ $isMemberPin ? 'Choose a new PIN' : 'Choose a new password' }}</h1>
            <form method="post" action="{{ route('password.update') }}" class="form-stack">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <label>Email address<input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required></label>
                @if ($isMemberPin)
                    <label>New six-digit PIN<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="new-password" required></label>
                    <label>Confirm new PIN<input type="password" name="pin_confirmation" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="new-password" required></label>
                    <button class="button button-primary button-wide" type="submit">Reset PIN</button>
                @else
                    <label>New password<input type="password" name="password" autocomplete="new-password" required></label>
                    <label>Confirm new password<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
                    <button class="button button-primary button-wide" type="submit">Update password</button>
                @endif
            </form>
        </div>
    </section>
    <p class="public-back-link"><a class="text-link" href="{{ route('home') }}#member-login">Back to member sign in</a></p>
@endsection
