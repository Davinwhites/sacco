@extends('layouts.app')

@section('title', 'Clients')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">CLIENT RECORDS</span><h1>Clients</h1><p class="muted">Search account number, name, or phone.</p></div>
        @can('members.create')<a class="button button-primary" href="{{ route('members.create') }}">Add client <span aria-hidden="true">＋</span></a>@endcan
    </div>
    <section class="panel">
        <form method="get" action="{{ route('members.index') }}" class="search-form">
            <label class="sr-only" for="member-search">Search clients</label>
            <input id="member-search" type="search" name="q" value="{{ $search }}" placeholder="Search by account no., name, phone…">
            <button class="button button-dark" type="submit">Search</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Account number</th><th>Name</th><th>Phone</th><th>Status</th><th>Joined</th><th></th></tr></thead>
                <tbody>
                @forelse ($members as $member)
                    <tr><td class="mono">{{ $member->member_no }}</td><td><strong>{{ $member->full_name }}</strong></td><td>{{ $member->phone ?: '—' }}</td><td><span class="status status-{{ $member->status }}">{{ ucfirst($member->status) }}</span></td><td>{{ $member->joined_at->format('d M Y') }}</td><td><a class="text-link" href="{{ route('members.show', $member) }}">Open →</a></td></tr>
                @empty
                    <tr><td colspan="6" class="empty-state">No clients found. Try a different search.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $members->links() }}</div>
    </section>
@endsection
