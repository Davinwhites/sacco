@extends('layouts.app')

@section('title', 'Staff administration')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">ACCESS CONTROL</span>
            <h1>Staff administration</h1>
            <p class="muted">Manage individual staff accounts. Every change is audited; your password is required to confirm changes.</p>
        </div>
    </div>

    <section class="form-card staff-create">
        <div class="panel-heading"><div><span class="eyebrow">NEW ACCOUNT</span><h2>Create staff account</h2></div></div>
        <form method="post" action="{{ route('staff.store') }}" class="form-grid">
            @csrf
            <label>Name<input name="name" value="{{ old('name') }}" maxlength="255" autocomplete="name" required></label>
            <label>Email<input type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email" required></label>
            <label>Role
                <select name="role" required>
                    <option value="">Choose a role</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected(old('role') === $role)>{{ str($role)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </select>
            </label>
            <label>New staff member's initial password<input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
            <label>Confirm initial password<input type="password" name="password_confirmation" minlength="12" autocomplete="new-password" required></label>
            <label>Your current administrator password<input type="password" name="current_password" autocomplete="current-password" required><small class="muted">Enter the password you use to sign in here, not the new staff member's password.</small></label>
            <div class="form-actions"><button class="button button-primary" type="submit">Create account</button></div>
        </form>
        <p class="muted staff-note">Set a unique password and deliver it to the staff member securely. Passwords are never included in audit records.</p>
    </section>

    <section class="panel staff-list">
        <div class="panel-heading"><div><span class="eyebrow">ACCOUNTS</span><h2>Staff accounts</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Access settings</th></tr></thead>
                <tbody>
                @forelse ($staff as $user)
                    <tr>
                        <td><strong>{{ $user->name }}</strong></td>
                        <td>{{ $user->email }}</td>
                        <td>{{ str($user->role ?? 'unassigned')->replace('_', ' ')->title() }}</td>
                        <td><span class="status status-{{ $user->is_active ? 'active' : 'closed' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td>
                            @if ($user->role === 'system_admin')
                                <small class="muted">Administrator account changes require the CLI.</small>
                            @elseif ((int) $user->id === (int) auth()->id())
                                <small class="muted">You cannot change your own role or access.</small>
                            @else
                                <form method="post" action="{{ route('staff.update', $user) }}" class="staff-edit">
                                    @csrf
                                    @method('PATCH')
                                    <label class="sr-only" for="role-{{ $user->id }}">Role for {{ $user->name }}</label>
                                    <select id="role-{{ $user->id }}" name="role" required>
                                        @foreach ($roles as $role)
                                            <option value="{{ $role }}" @selected($user->role === $role)>{{ str($role)->replace('_', ' ')->title() }}</option>
                                        @endforeach
                                    </select>
                                    <label class="staff-active"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($user->is_active)> Active</label>
                                    <input type="password" name="current_password" aria-label="Confirm your password" placeholder="Your password" autocomplete="current-password" required>
                                    <button class="button button-quiet" type="submit">Save</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-state">No staff accounts found.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $staff->links() }}</div>
    </section>
@endsection
