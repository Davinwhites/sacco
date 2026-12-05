@extends('layouts.app')

@section('title', 'Audit trail')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">ACTIVITY RECORDS</span>
            <h1>Audit trail</h1>
            <p class="muted">Review recorded actions for this SACCO. This view shows only actions currently written by the application.</p>
        </div>
        @can('reports.export')
            <a class="button button-primary" href="{{ route('reports.export', ['dataset' => 'audit'] + request()->query()) }}">Download audit CSV</a>
        @endcan
    </div>

    <section class="panel">
        <form method="get" action="{{ route('audit.index') }}" class="search-form">
            <label>From<input type="date" name="from" value="{{ $data['from'] ?? '' }}"></label>
            <label>To<input type="date" name="to" value="{{ $data['to'] ?? '' }}"></label>
            <label>Action
                <select name="action">
                    <option value="">All recorded actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(($data['action'] ?? '') === $action)>{{ $action }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-dark" type="submit">Filter</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date & time</th><th>Action</th><th>Staff account</th><th>Record</th><th>Reference / reason</th><th>Recorded changes</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d M Y H:i:s') }}</td>
                            <td><span class="mono">{{ $log->action }}</span></td>
                            <td>{{ $log->user_name ?? 'System / unavailable' }}<small class="block muted">{{ $log->user_email }}</small></td>
                            <td>{{ class_basename($log->subject_type ?? 'Record') }} #{{ $log->subject_id ?? '—' }}</td>
                            <td>{{ $log->reference ?? '—' }}<small class="block muted">{{ $log->reason }}</small></td>
                            <td>
                                @if ($log->before || $log->after)
                                    <details>
                                        <summary>View changes</summary>
                                        <small class="block">Before: {{ $log->before ?: '—' }}</small>
                                        <small class="block">After: {{ $log->after ?: '—' }}</small>
                                    </details>
                                @else
                                    <span class="muted">No change details recorded</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No audit entries match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $logs->links() }}</div>
    </section>
    <p class="muted">Audit events are not yet comprehensive or protected by database-level tamper-evidence controls. Do not treat this screen as a complete immutable audit book.</p>
@endsection
