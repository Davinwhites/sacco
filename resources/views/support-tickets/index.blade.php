@extends('layouts.app')

@section('title', 'Support requests')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">MEMBER SUPPORT</span>
            <h1>Support requests</h1>
            <p class="muted">Review member help requests, update their status, and record staff follow-up.</p>
        </div>
    </div>

    <section class="panel">
        <div class="panel-heading">
            <div><span class="eyebrow">REQUESTS</span><h2>Open and recent tickets</h2></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Category</th>
                        <th>Subject</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Updated</th>
                        <th>Follow-up</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($tickets as $ticket)
                    <tr>
                        <td><strong>{{ $ticket->member->full_name }}</strong><br><small class="muted mono">{{ $ticket->member->member_no }}</small></td>
                        <td>{{ ucfirst($ticket->category) }}</td>
                        <td>
                            <strong>{{ $ticket->subject }}</strong>
                            <div class="muted">{{ \Illuminate\Support\Str::limit($ticket->message, 120) }}</div>
                        </td>
                        <td><span class="status status-{{ $ticket->priority === 'urgent' ? 'closed' : ($ticket->priority === 'high' ? 'frozen' : 'active') }}">{{ ucfirst($ticket->priority) }}</span></td>
                        <td><span class="status status-{{ $ticket->status === 'new' ? 'frozen' : ($ticket->status === 'closed' ? 'closed' : 'active') }}">{{ str($ticket->status)->replace('_', ' ')->title() }}</span></td>
                        <td>{{ $ticket->updated_at->format('d M Y, H:i') }}</td>
                        <td>
                            <form method="post" action="{{ route('support-tickets.update', $ticket) }}" class="staff-edit">
                                @csrf
                                @method('PATCH')
                                <label class="sr-only" for="status-{{ $ticket->id }}">Status</label>
                                <select id="status-{{ $ticket->id }}" name="status" required>
                                    @foreach (['new', 'in_progress', 'resolved', 'closed'] as $status)
                                        <option value="{{ $status }}" @selected($ticket->status === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>
                                    @endforeach
                                </select>
                                <label class="sr-only" for="priority-{{ $ticket->id }}">Priority</label>
                                <select id="priority-{{ $ticket->id }}" name="priority">
                                    @foreach (['low', 'normal', 'high', 'urgent'] as $priority)
                                        <option value="{{ $priority }}" @selected($ticket->priority === $priority)>{{ ucfirst($priority) }}</option>
                                    @endforeach
                                </select>
                                <textarea name="response" rows="2" placeholder="Internal follow-up note">{{ old('response', $ticket->response) }}</textarea>
                                <button class="button button-quiet" type="submit">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty-state">No support requests have been submitted yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $tickets->links() }}</div>
    </section>
@endsection
