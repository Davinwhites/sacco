@extends('layouts.app')

@section('title', 'Member statement')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">MEMBER ACCOUNT</span><h1>Statement</h1><p class="muted">{{ $member->full_name }} · {{ $member->member_no }}</p></div>
        <a class="text-link" href="{{ $isMemberView ? route('portal.home') : route('members.show', $member) }}">← Back</a>
    </div>
    <section class="panel statement-filter">
        <form method="get" class="form-grid">
            <label>Period
                <select name="period" id="statement-period">
                    <option value="week" @selected($dates['period'] === 'week')>This week</option>
                    <option value="month" @selected($dates['period'] === 'month')>This month</option>
                    <option value="year" @selected($dates['period'] === 'year')>This year</option>
                    <option value="custom" @selected($dates['period'] === 'custom')>Custom dates</option>
                </select>
            </label>
            <label>From<input type="date" name="from" value="{{ $dates['from'] }}"></label>
            <label>To<input type="date" name="to" value="{{ $dates['to'] }}"></label>
            <div class="form-actions"><button class="button button-primary" type="submit">View statement</button>
                @if ($isMemberView)
                    <a class="button button-quiet" href="{{ route('portal.statement.full.download', request()->query()) }}">Download copy</a>
                @else
                    <a class="button button-quiet" href="{{ route('members.statement.download', [$member, ...request()->query()]) }}">Download copy</a>
                @endif
                <button class="button button-quiet" type="button" onclick="window.print()">Print / save as PDF</button>
            </div>
        </form>
    </section>
    @include('statements.document')
@endsection
