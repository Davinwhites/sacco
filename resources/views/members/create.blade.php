@extends('layouts.app')

@section('title', 'Add client')

@section('content')
    <div class="page-heading"><div><span class="eyebrow">CLIENT RECORDS</span><h1>Register a client</h1><p class="muted">Enter the client's contact and account details. The client creates their own password from a one-time email link.</p></div><a class="text-link" href="{{ route('members.index') }}">← Back to clients</a></div>
    <section class="form-card">
        <form method="post" action="{{ route('members.store') }}" class="form-grid" enctype="multipart/form-data">
            @csrf
            <p class="muted form-span">A unique account number will be generated automatically when the client is registered.</p>
            <label>Full name<input name="full_name" value="{{ old('full_name') }}" maxlength="255" autocomplete="name" required></label>
            <label>Email address<input type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="email" required></label>
            <label>Phone number<input type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" autocomplete="tel" required></label>
            <label>National ID number (NIN)<input name="national_id_number" value="{{ old('national_id_number') }}" maxlength="32" autocomplete="off"><small class="muted">Stored encrypted; enter only when collected with the client's consent.</small></label>
            <label>Occupation / job<input name="occupation" value="{{ old('occupation') }}" maxlength="120"></label>
            <label class="form-span">Location / address<input name="location" value="{{ old('location') }}" maxlength="180" autocomplete="street-address"></label>
            <label>Next of kin name<input name="next_of_kin_name" value="{{ old('next_of_kin_name') }}" maxlength="255"></label>
            <label>Next of kin phone<input type="tel" name="next_of_kin_phone" value="{{ old('next_of_kin_phone') }}" maxlength="30"></label>
            <label>Relationship to client<input name="next_of_kin_relationship" value="{{ old('next_of_kin_relationship') }}" maxlength="80"></label>
            @foreach ($customFields as $customField)
                @php($customFieldName = 'custom_fields['.$customField->key.']')
                @php($customFieldId = 'custom-field-'.$customField->key)
                @if ($customField->type === 'checkbox')
                    <label class="check-row">
                        <input id="{{ $customFieldId }}" type="checkbox" name="{{ $customFieldName }}" value="1" @checked(old('custom_fields.'.$customField->key)) @required($customField->is_required)>
                        {{ $customField->label }}@if ($customField->is_required) <span aria-hidden="true">*</span>@endif
                    </label>
                @else
                    <label for="{{ $customFieldId }}">
                        {{ $customField->label }}@if ($customField->is_required) <span aria-hidden="true">*</span>@endif
                        @if ($customField->type === 'select')
                            <select id="{{ $customFieldId }}" name="{{ $customFieldName }}" @required($customField->is_required)>
                                <option value="">Choose an option</option>
                                @foreach ($customField->options ?? [] as $option)
                                    <option value="{{ $option }}" @selected(old('custom_fields.'.$customField->key) === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @else
                            <input
                                id="{{ $customFieldId }}"
                                type="{{ $customField->type === 'number' ? 'number' : ($customField->type === 'date' ? 'date' : 'text') }}"
                                name="{{ $customFieldName }}"
                                value="{{ old('custom_fields.'.$customField->key) }}"
                                @if ($customField->type === 'number') step="any" @endif
                                @required($customField->is_required)
                            >
                        @endif
                    </label>
                @endif
            @endforeach
            <label>Client photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"><small class="muted">Optional image, up to 2 MB. Stored privately and shown only to authorized viewers.</small></label>
            <div class="form-actions"><button class="button button-primary" type="submit">Register client & send setup link</button><a class="button button-quiet" href="{{ route('members.index') }}">Cancel</a></div>
        </form>
        <p class="muted staff-note">No password is entered or shared by staff. The client receives an individual link that expires after 48 hours and can only be used once to choose a private password.</p>
    </section>
@endsection
