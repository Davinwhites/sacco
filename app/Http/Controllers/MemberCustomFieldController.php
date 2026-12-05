<?php

namespace App\Http\Controllers;

use App\Models\MemberCustomField;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MemberCustomFieldController extends Controller
{
    private const FIELD_TYPES = ['text', 'number', 'date', 'select', 'checkbox'];

    public function index(): View
    {
        $fields = MemberCustomField::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('members.fields', compact('fields'));
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'in:'.implode(',', self::FIELD_TYPES)],
            'is_required' => ['sometimes', 'boolean'],
            'options' => ['nullable', 'string', 'max:2000'],
        ]);

        $key = Str::slug($data['label']);
        if ($key === '') {
            throw ValidationException::withMessages([
                'label' => 'Enter a label that can be used to identify this field.',
            ]);
        }

        $options = $data['type'] === 'select'
            ? $this->parseOptions($data['options'] ?? '')
            : null;

        if ($data['type'] === 'select' && $options === []) {
            throw ValidationException::withMessages([
                'options' => 'Enter at least one choice, with one choice on each line.',
            ]);
        }
        if (count($options ?? []) > 50 || collect($options ?? [])->contains(
            fn (string $option): bool => Str::length($option) > 120,
        )) {
            throw ValidationException::withMessages([
                'options' => 'Use no more than 50 choices, with each choice 120 characters or fewer.',
            ]);
        }

        $baseKey = $key;
        $suffix = 2;
        while (MemberCustomField::query()->where('key', $key)->exists()) {
            $key = $baseKey.'-'.$suffix;
            $suffix++;
        }

        $field = MemberCustomField::query()->create([
            'key' => $key,
            'label' => $data['label'],
            'type' => $data['type'],
            'is_required' => $request->boolean('is_required'),
            'options' => $options,
            'is_active' => true,
            'sort_order' => ((int) MemberCustomField::query()->max('sort_order')) + 1,
        ]);

        $auditLogger->log(
            'member.custom_field.created',
            (int) $request->user()->id,
            MemberCustomField::class,
            (int) $field->id,
            $field->label,
            after: [
                'key' => $field->key,
                'label' => $field->label,
                'type' => $field->type,
                'is_required' => $field->is_required,
            ],
        );

        return redirect()->route('settings.member-fields.index')
            ->with('status', 'Member registration field added.');
    }

    public function updateStatus(
        Request $request,
        MemberCustomField $field,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);
        $wasActive = $field->is_active;
        $field->update(['is_active' => $request->boolean('is_active')]);

        $auditLogger->log(
            'member.custom_field.status_changed',
            (int) $request->user()->id,
            MemberCustomField::class,
            (int) $field->id,
            $field->label,
            before: ['is_active' => $wasActive],
            after: ['is_active' => $field->is_active],
        );

        return redirect()->route('settings.member-fields.index')
            ->with('status', 'Member registration field status updated.');
    }

    /**
     * @return list<string>
     */
    private function parseOptions(string $rawOptions): array
    {
        return collect(preg_split('/\R/u', $rawOptions) ?: [])
            ->map(fn (string $option): string => trim($option))
            ->filter(fn (string $option): bool => $option !== '')
            ->unique()
            ->values()
            ->all();
    }
}
