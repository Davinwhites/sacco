@extends('layouts.app')

@section('title', $member->full_name)

@section('content')
    <div class="page-heading">
        <div class="member-profile-heading">
            @if ($canViewIdentity && $member->photo_path)<img class="member-avatar" src="{{ route('members.photo', $member) }}" alt="Photo of {{ $member->full_name }}">@endif
            <div><span class="eyebrow">CLIENT PROFILE</span><h1>{{ $member->full_name }}</h1><p class="muted mono">{{ $member->member_no }} · Joined {{ $member->joined_at->format('d M Y') }}</p></div>
        </div>
        <span class="status status-{{ $member->status }}">{{ ucfirst($member->status) }}</span>
    </div>
    <section class="panel member-details">
        <div class="panel-heading"><div><span class="eyebrow">IDENTITY & CONTACT</span><h2>Client details</h2></div></div>
        <dl class="member-detail-grid">
            <div><dt>Phone</dt><dd>{{ $member->phone ?: '—' }}</dd></div>
            @if ($canViewIdentity)
                <div><dt>National ID number</dt><dd>{{ $member->national_id_number ?: '—' }}</dd></div>
                <div><dt>Occupation</dt><dd>{{ $member->occupation ?: '—' }}</dd></div>
                <div><dt>Location</dt><dd>{{ $member->location ?: '—' }}</dd></div>
                <div><dt>Next of kin</dt><dd>{{ $member->next_of_kin_name ?: '—' }}</dd></div>
                <div><dt>Next of kin phone</dt><dd>{{ $member->next_of_kin_phone ?: '—' }}</dd></div>
                <div><dt>Relationship</dt><dd>{{ $member->next_of_kin_relationship ?: '—' }}</dd></div>
                @foreach ($customFields as $customField)
                    @if (array_key_exists($customField->key, $member->custom_fields ?? []))
                        @php($customValue = $member->custom_fields[$customField->key])
                        <div>
                            <dt>{{ $customField->label }}</dt>
                            <dd>{{ $customField->type === 'checkbox' ? ($customValue ? 'Yes' : 'No') : $customValue }}</dd>
                        </div>
                    @endif
                @endforeach
            @else
                <div><dt>Identity details</dt><dd>Restricted to authorized roles</dd></div>
            @endif
        </dl>
        <p class="muted portal-footnote">Identity details are confidential. Access is restricted by staff role and recorded in the application audit trail.</p>
        @can('members.view')<div class="form-actions"><a class="button button-quiet" href="{{ route('members.statement', $member) }}">View / print statement</a></div>@endcan
    </section>
    @can('savings.account.open')<div class="form-actions"><a class="button button-primary" href="{{ route('savings.create', $member) }}">Open savings account</a></div>@endcan
    @can('members.update')
        <section class="panel portal-account-panel">
            <div class="panel-heading"><div><span class="eyebrow">CLIENT ACCESS</span><h2>Self-service portal</h2></div></div>
            @if ($member->portalUser)
                <div class="portal-user-summary">
                    <p>Portal sign-in: <strong>{{ $member->portalUser->email }}</strong></p>
                    <p>Access status: <span class="status status-{{ $member->portalUser->is_active ? 'active' : 'closed' }}">{{ $member->portalUser->is_active ? 'Active' : 'Inactive' }}</span></p>
                    @if ($member->portalUser->password_setup_required)
                        <p class="muted">The member has not set a personal PIN yet.</p>
                        <form method="post" action="{{ route('members.portal-account.setup-link', $member) }}" class="portal-access-form">
                            @csrf
                            <label>Your current staff password<input type="password" name="current_password" autocomplete="current-password" required><small class="muted">Enter the password you use to sign in here.</small></label>
                            <button class="button button-quiet" type="submit">Resend secure PIN setup link</button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('members.portal-account.update', $member) }}" class="portal-access-form">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_active" value="0">
                        <label class="check-row"><input type="checkbox" name="is_active" value="1" @checked($member->portalUser->is_active)> Allow client portal sign-in</label>
                        <label>Your current staff password<input type="password" name="current_password" autocomplete="current-password" required><small class="muted">Enter the password you use to sign in here.</small></label>
                        <button class="button button-quiet" type="submit">Update portal access</button>
                    </form>
                </div>
            @else
                <p class="muted portal-footnote">Only create access after verifying the member's identity and email. The member creates their own PIN from a one-time setup link.</p>
                <form method="post" action="{{ route('members.portal-account.store', $member) }}" class="form-grid">
                    @csrf
                    <label>Verified email<input type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email" required></label>
                    <label>Your current staff password<input type="password" name="current_password" autocomplete="current-password" required><small class="muted">Enter the password you use to sign in here, not the client's new password.</small></label>
                    <div class="form-actions"><button class="button button-primary" type="submit">Create access & send PIN setup link</button></div>
                </form>
            @endif
        </section>
    @endcan
    @if ($canViewSavings)
        <section class="panel">
            <div class="panel-heading"><div><span class="eyebrow">SAVINGS</span><h2>Accounts</h2></div></div>
            <div class="table-wrap">
                <table><thead><tr><th>Account number</th><th>Status</th><th>Balance</th><th></th></tr></thead><tbody>
                @forelse ($member->savingsAccounts as $account)
                    <tr><td class="mono">{{ $account->account_no }}</td><td><span class="status status-{{ $account->status }}">{{ ucfirst($account->status) }}</span></td><td>{{ $account->balance }} {{ $activeTenant->currency }}</td><td><a class="text-link" href="{{ route('savings.show', $account) }}">Open →</a></td></tr>
                @empty
                    <tr><td colspan="4" class="empty-state">No savings accounts are linked to this client.</td></tr>
                @endforelse
                </tbody></table>
            </div>
        </section>
    @endif
@endsection
