@extends('layouts.app')

@section('title', 'Client registration fields')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">SACCO SETTINGS</span><h1>Client registration fields</h1><p class="muted">Add tenant-specific fields to the client form. Custom client values are encrypted at rest.</p></div>
    </div>
    <section class="form-card">
        <div class="panel-heading"><div><span class="eyebrow">NEW FIELD</span><h2>Configure a registration field</h2></div></div>
        <form method="post" action="{{ route('settings.member-fields.store') }}" class="form-grid">
            @csrf
            <label>Field label<input name="label" value="{{ old('label') }}" maxlength="100" required></label>
            <label>Field type
                <select name="type" required>
                    <option value="text" @selected(old('type', 'text') === 'text')>Short text</option>
                    <option value="number" @selected(old('type') === 'number')>Number</option>
                    <option value="date" @selected(old('type') === 'date')>Date</option>
                    <option value="select" @selected(old('type') === 'select')>Single choice</option>
                    <option value="checkbox" @selected(old('type') === 'checkbox')>Yes / no</option>
                </select>
            </label>
            <label class="form-span">Choices <span class="muted">(single choice only, one per line)</span>
                <textarea name="options" rows="4" maxlength="2000">{{ old('options') }}</textarea>
            </label>
            <label class="check-row"><input type="checkbox" name="is_required" value="1" @checked(old('is_required'))> Require a value when registering a client</label>
            <div class="form-actions"><button class="button button-primary" type="submit">Add field</button></div>
        </form>
    </section>
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">CURRENT FIELDS</span><h2>Registration form fields</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Label</th><th>Type</th><th>Required</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($fields as $field)
                    <tr>
                        <td><strong>{{ $field->label }}</strong></td>
                        <td>{{ ucfirst($field->type) }}</td>
                        <td>{{ $field->is_required ? 'Yes' : 'No' }}</td>
                        <td><span class="status status-{{ $field->is_active ? 'active' : 'closed' }}">{{ $field->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td>
                            <form method="post" action="{{ route('settings.member-fields.status', $field) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $field->is_active ? '0' : '1' }}">
                                <button class="button button-quiet" type="submit">{{ $field->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">No custom fields are configured. Standard client details remain available on the registration form.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="muted">Fields are deactivated rather than deleted so existing client records are retained.</p>
    </section>
@endsection
