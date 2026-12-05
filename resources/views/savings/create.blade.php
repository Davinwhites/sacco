@extends('layouts.app')

@section('title', 'Open savings account')

@section('content')
    <div class="page-heading"><div><span class="eyebrow">SAVINGS</span><h1>Open an account</h1><p class="muted">For {{ $member->full_name }} · {{ $member->member_no }}</p></div></div>
    <section class="form-card">
        <form method="post" action="{{ route('savings.store', $member) }}" class="form-stack">
            @csrf
            <label>Account number<input name="account_no" value="{{ old('account_no') }}" maxlength="30" required></label>
            <div class="form-actions"><button class="button button-primary" type="submit">Open account</button><a class="button button-quiet" href="{{ route('members.show', $member) }}">Cancel</a></div>
        </form>
    </section>
@endsection
