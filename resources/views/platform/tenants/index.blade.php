@extends('layouts.app')

@section('title', 'SACCO organizations')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">PLATFORM ADMINISTRATION</span>
            <h1>SACCO organizations</h1>
            <p class="muted">Create a tenant organization and its first technical administrator. The administrator code is used at sign-in.</p>
        </div>
    </div>

    <section class="form-card">
        <div class="panel-heading"><div><span class="eyebrow">NEW ORGANIZATION</span><h2>Provision a SACCO</h2></div></div>
        <form method="post" action="{{ route('platform.tenants.store') }}" class="form-grid">
            @csrf
            <label>Organization code<input name="code" value="{{ old('code') }}" maxlength="24" pattern="[A-Z0-9][A-Z0-9_-]*" autocomplete="off" required><small>Share this code securely with members and staff.</small></label>
            <label>Display name<input name="name" value="{{ old('name') }}" maxlength="255" required></label>
            <label>Registered legal name<input name="legal_name" value="{{ old('legal_name') }}" maxlength="255"></label>
            <label>Location<input name="location" value="{{ old('location') }}" maxlength="255"></label>
            <label>Address<input name="address" value="{{ old('address') }}" maxlength="255"></label>
            <label>Contact phone<input name="phone" value="{{ old('phone') }}" maxlength="40"></label>
            <label>Contact email<input type="email" name="email" value="{{ old('email') }}" maxlength="255"></label>
            <label>Currency code<input name="currency" value="{{ old('currency', 'UGX') }}" minlength="3" maxlength="3" pattern="[A-Z]{3}" required></label>
            <label>First administrator name<input name="admin_name" value="{{ old('admin_name') }}" maxlength="255" required></label>
            <label>First administrator email<input type="email" name="admin_email" value="{{ old('admin_email') }}" maxlength="255" required></label>
            <label>Initial password<input type="password" name="admin_password" minlength="12" autocomplete="new-password" required></label>
            <label>Confirm initial password<input type="password" name="admin_password_confirmation" minlength="12" autocomplete="new-password" required></label>
            <div class="form-actions"><button class="button button-primary" type="submit">Create organization</button></div>
        </form>
    </section>

    <section class="panel staff-list">
        <div class="panel-heading"><div><span class="eyebrow">REGISTERED TENANTS</span><h2>Organizations</h2></div></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Organization</th><th>Code</th><th>Location</th><th>Currency</th><th>Accounts</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($tenants as $tenant)
                        <tr>
                            <td><strong>{{ $tenant->name }}</strong><br><small class="muted">{{ $tenant->legal_name }}</small></td>
                            <td><code>{{ $tenant->code }}</code></td>
                            <td>{{ $tenant->location ?? '—' }}</td>
                            <td>{{ $tenant->currency }}</td>
                            <td>{{ $tenant->users_count }}</td>
                            <td><span class="status status-{{ $tenant->is_active ? 'active' : 'closed' }}">{{ $tenant->is_active ? 'Active' : 'Inactive' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No organizations found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $tenants->links() }}</div>
    </section>
@endsection
