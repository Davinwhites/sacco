@extends('layouts.app')

@section('title', 'Account')

@section('content')
    <div class="page-heading member-subheading">
        <div><span class="eyebrow">MY ACCOUNT</span><h1>Account settings</h1><p class="muted">Manage your profile and account security.</p></div>
    </div>
    <section class="member-profile-card">
        <div class="member-profile-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($member->full_name)->explode(' ')->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('') }}</div>
        <div class="member-profile-identity"><strong>{{ $member->full_name }}</strong><small>Member number {{ $member->member_no }}</small></div>
        <span class="member-status">{{ ucfirst($member->status) }}</span>
    </section>
    <section class="member-profile-list">
        <h2>Profile</h2>
        <div class="member-profile-item"><span><small>REGISTERED EMAIL</small><strong>{{ $email }}</strong></span></div>
        <div class="member-profile-item"><span><small>PHONE</small><strong>{{ $member->phone ?: 'Not provided' }}</strong></span></div>
        <div class="member-profile-item"><span><small>MEMBER NUMBER</small><strong>{{ $member->member_no }}</strong></span></div>
        <a class="member-profile-item" href="{{ route('account.security.edit') }}"><span><strong>PIN &amp; security</strong><small>Change your PIN · sign-in verification required on new devices</small></span><b aria-hidden="true">›</b></a>
    </section>
    <section class="member-profile-list">
        <h2>Legal and compliance</h2>
        <a class="member-profile-item" href="{{ route('terms') }}"><span><strong>Terms and conditions</strong><small>Read the website terms</small></span><b aria-hidden="true">›</b></a>
        <a class="member-profile-item" href="{{ route('privacy') }}"><span><strong>Privacy policy</strong><small>Read how account information is handled</small></span><b aria-hidden="true">›</b></a>
    </section>
    <section class="member-profile-list">
        <h2>Help &amp; support</h2>
        <form method="post" action="{{ route('portal.support.store') }}" class="form-grid member-profile-support">
            @csrf
            <label>Category
                <select name="category" required>
                    <option value="general">General</option>
                    <option value="account">Account</option>
                    <option value="savings">Savings</option>
                    <option value="loan">Loan</option>
                    <option value="other">Other</option>
                </select>
            </label>
            <label>Priority
                <select name="priority">
                    <option value="normal">Normal</option>
                    <option value="high">High</option>
                    <option value="urgent">Urgent</option>
                </select>
            </label>
            <label class="form-span">Subject<input name="subject" maxlength="160" required></label>
            <label class="form-span">Message<textarea name="message" rows="4" maxlength="2000" required></textarea></label>
            <div class="form-actions"><button class="button button-primary" type="submit">Report a problem</button></div>
        </form>
        @foreach ($supportTickets as $ticket)
            <article class="member-request-row">
                <span class="member-request-icon" aria-hidden="true">!</span>
                <span class="member-request-details"><strong>{{ $ticket->subject }}</strong><small>{{ \Illuminate\Support\Carbon::parse($ticket->created_at)->format('d M Y') }} · {{ str($ticket->status)->replace('_', ' ')->title() }}</small></span>
            </article>
        @endforeach
    </section>
    <section class="member-profile-app-info">
        <strong>App information</strong>
        <span>Member portal · Secure web version</span>
        <small>Online balances are recorded information, not a certified statement.</small>
    </section>
    <form method="post" action="{{ route('logout') }}" class="member-profile-logout">
        @csrf
        <button type="submit">Sign out</button>
    </form>
@endsection
