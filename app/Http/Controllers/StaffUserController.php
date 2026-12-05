<?php

namespace App\Http\Controllers;

use App\Domain\Security\PermissionMatrix;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffUserController extends Controller
{
    public function index(): View
    {
        $staff = User::query()
            ->where('tenant_id', auth()->user()->tenant_id)
            ->whereNotNull('role')
            ->where('role', '!=', 'member')
            ->orderBy('name')
            ->paginate(20);
        $roles = $this->assignableRoles();

        return view('staff.index', compact('staff', 'roles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')
                    ->where('tenant_id', $request->user()->tenant_id)
                    ->where('role', $request->input('role')),
            ],
            'role' => ['required', Rule::in($this->assignableRoles())],
            'password' => ['required', 'string', 'confirmed', 'min:12'],
            'current_password' => ['required', 'current_password'],
        ]);

        DB::transaction(function () use ($data, $request): void {
            $user = new User;
            $user->forceFill([
                'tenant_id' => $request->user()->tenant_id,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $data['role'],
                'is_active' => true,
            ])->save();

            app(AuditLogger::class)->log(
                'user.created',
                (int) $request->user()->id,
                User::class,
                (int) $user->id,
                $user->email,
                after: ['name' => $user->name, 'role' => $user->role, 'is_active' => true],
            );
        });

        return redirect()->route('staff.index')->with('status', 'Staff account created.');
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in($this->assignableRoles())],
            'is_active' => ['required', 'boolean'],
            'current_password' => ['required', 'current_password'],
        ]);

        abort_if(
            (int) $request->user()->id === (int) $staff->id || $staff->role === 'system_admin',
            403,
        );

        DB::transaction(function () use ($data, $request, $staff): void {
            $lockedStaff = User::query()->lockForUpdate()->findOrFail($staff->id);
            $before = ['role' => $lockedStaff->role, 'is_active' => $lockedStaff->is_active];
            $lockedStaff->forceFill([
                'role' => $data['role'],
                'is_active' => (bool) $data['is_active'],
            ])->save();
            DB::table('privileged_login_challenges')->where('user_id', $lockedStaff->id)
                ->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);

            app(AuditLogger::class)->log(
                'user.updated',
                (int) $request->user()->id,
                User::class,
                (int) $lockedStaff->id,
                $lockedStaff->email,
                before: $before,
                after: ['role' => $lockedStaff->role, 'is_active' => $lockedStaff->is_active],
            );
        });

        return redirect()->route('staff.index')->with('status', 'Staff account updated.');
    }

    /**
     * @return array<int, string>
     */
    private function assignableRoles(): array
    {
        return array_values(array_diff(array_keys(PermissionMatrix::MATRIX), ['system_admin', 'member']));
    }
}
