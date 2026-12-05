<?php

namespace App\Http\Controllers;

use App\Domain\Security\PermissionMatrix;
use App\Models\Member;
use App\Models\MemberCustomField;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Members\MemberPortalSetupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $members = Member::query()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('member_no', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->orderBy('member_no')
            ->paginate(20)
            ->withQueryString();

        return view('members.index', compact('members', 'search'));
    }

    public function create(): View
    {
        $customFields = MemberCustomField::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('members.create', compact('customFields'));
    }

    public function store(Request $request, MemberPortalSetupService $setup): RedirectResponse
    {
        $customFields = MemberCustomField::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $rules = [
            'full_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')
                    ->where('tenant_id', $request->user()->tenant_id)
                    ->where('role', 'member'),
            ],
            'phone' => ['required', 'string', 'max:30', Rule::unique('members', 'phone')->where('tenant_id', $request->user()->tenant_id)],
            'national_id_number' => ['nullable', 'string', 'max:32'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:180'],
            'next_of_kin_name' => ['nullable', 'string', 'max:255'],
            'next_of_kin_phone' => ['nullable', 'string', 'max:30'],
            'next_of_kin_relationship' => ['nullable', 'string', 'max:80'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'custom_fields' => ['sometimes', 'array'],
        ];

        foreach ($customFields as $customField) {
            $rules['custom_fields.'.$customField->key] = [
                $customField->is_required ? 'required' : 'nullable',
                ...match ($customField->type) {
                    'number' => ['numeric'],
                    'date' => ['date_format:Y-m-d'],
                    'select' => [Rule::in($customField->options ?? [])],
                    'checkbox' => ['boolean'],
                    default => ['string', 'max:255'],
                },
            ];
        }

        $data = Validator::make($request->all(), $rules)->validate();
        $customValues = [];
        foreach ($customFields as $customField) {
            if (! array_key_exists($customField->key, $data['custom_fields'] ?? [])) {
                continue;
            }

            $value = $data['custom_fields'][$customField->key];
            $customValues[$customField->key] = $customField->type === 'checkbox'
                ? (bool) $value
                : $value;
        }

        $member = DB::transaction(function () use ($data, $customValues, $request, $setup): Member {
            $member = Member::create([
                'full_name' => $data['full_name'],
                'phone' => $data['phone'],
                'joined_at' => now()->toDateString(),
                'national_id_number' => $data['national_id_number'] ?? null,
                'occupation' => $data['occupation'] ?? null,
                'location' => $data['location'] ?? null,
                'next_of_kin_name' => $data['next_of_kin_name'] ?? null,
                'next_of_kin_phone' => $data['next_of_kin_phone'] ?? null,
                'next_of_kin_relationship' => $data['next_of_kin_relationship'] ?? null,
                'custom_fields' => $customValues,
            ]);
            $user = new User;
            $user->forceFill([
                'tenant_id' => $member->tenant_id,
                'name' => $member->full_name,
                'email' => $data['email'],
                'password' => Str::random(64),
                'role' => 'member',
                'is_active' => true,
                'member_id' => $member->id,
                'password_setup_required' => true,
            ])->save();

            app(AuditLogger::class)->log(
                'member.created',
                (int) $request->user()->id,
                Member::class,
                (int) $member->id,
                $member->member_no,
                after: ['member_no' => $member->member_no, 'status' => $member->status],
            );
            $setup->issue($user, (int) $request->user()->id);

            return $member;
        });

        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store(
                'member-photos/'.(int) $request->user()->tenant_id,
            );
            if (! $photoPath) {
                throw new \RuntimeException('Member photo could not be stored.');
            }
            $member->forceFill(['photo_path' => $photoPath])->save();
        }

        $response = redirect()->route('members.show', $member)
            ->with('status', 'Member registered. The one-time PIN setup notification was processed.');

        if (config('mail.default') === 'log') {
            $response->with('mail_notice', 'Local mail is set to log-only: the member has not received an email. Configure an email provider before onboarding real members; this setup link is in the application log.');
        }

        return $response;
    }

    public function show(Member $member): View
    {
        $canViewSavings = PermissionMatrix::can(auth()->user()->role, 'savings.view');
        $canViewIdentity = PermissionMatrix::can(auth()->user()->role, 'members.identity.view');
        if (PermissionMatrix::can(auth()->user()->role, 'members.update')) {
            $member->load('portalUser');
        }
        if ($canViewSavings) {
            $member->load('savingsAccounts');
        }

        $customFields = $canViewIdentity
            ? MemberCustomField::query()->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        return view('members.show', compact('member', 'canViewSavings', 'canViewIdentity', 'customFields'));
    }

    public function photo(Member $member)
    {
        $user = auth()->user();
        abort_unless(PermissionMatrix::can($user->role, 'members.identity.view')
            || ((int) $user->member_id === (int) $member->id
                && PermissionMatrix::can($user->role, 'own.statement.view')), 403);
        abort_unless((int) $member->tenant_id === (int) $user->tenant_id, 404);
        abort_unless($member->photo_path, 404);
        abort_unless(str_starts_with($member->photo_path, 'member-photos/'.(int) auth()->user()->tenant_id.'/'), 404);

        return Storage::disk()->response($member->photo_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
