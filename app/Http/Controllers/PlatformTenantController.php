<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class PlatformTenantController extends Controller
{
    public function index(): View
    {
        $tenants = Tenant::query()->withCount('users')->orderBy('name')->paginate(20);

        return view('platform.tenants.index', compact('tenants'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', 'unique:tenants,code'],
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'confirmed', 'min:12'],
        ]);

        $tenant = DB::transaction(function () use ($data, $request): Tenant {
            $tenant = Tenant::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'legal_name' => $data['legal_name'] ?? null,
                'location' => $data['location'] ?? null,
                'address' => $data['address'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'currency' => $data['currency'],
                'cash_account_code' => '1010',
                'member_savings_account_code' => '2010',
                'loan_receivable_account_code' => '1300',
                'interest_income_account_code' => '4010',
                'penalties_income_account_code' => '4020',
                'processing_fee_income_account_code' => '4030',
            ]);

            $admin = new User;
            $admin->forceFill([
                'tenant_id' => $tenant->id,
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => Hash::make($data['admin_password']),
                'role' => 'system_admin',
                'is_active' => true,
            ])->save();

            DB::table('chart_of_accounts')->insert([
                [
                    'tenant_id' => $tenant->id,
                    'code' => $tenant->cash_account_code,
                    'name' => 'Cash (placeholder)',
                    'type' => 'asset',
                    'is_control' => false,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->id,
                    'code' => $tenant->member_savings_account_code,
                    'name' => 'Member savings (placeholder)',
                    'type' => 'liability',
                    'is_control' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->id,
                    'code' => $tenant->processing_fee_income_account_code,
                    'name' => 'Loan processing fee income',
                    'type' => 'income',
                    'is_control' => false,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            app(AuditLogger::class)->logPlatform(
                'tenant.created',
                (int) $request->user()->id,
                Tenant::class,
                (int) $tenant->id,
                $tenant->code,
                ['name' => $tenant->name, 'code' => $tenant->code],
            );

            return $tenant;
        });

        return redirect()->route('platform.tenants.index')
            ->with('status', "SACCO {$tenant->code} created. Its system administrator can now sign in.");
    }
}
