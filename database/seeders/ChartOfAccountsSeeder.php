<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DB::table('tenants')->get() as $tenant) {
            DB::table('chart_of_accounts')->upsert([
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
                    'code' => $tenant->share_capital_account_code,
                    'name' => 'Member share capital (placeholder)',
                    'type' => 'liability',
                    'is_control' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->id,
                    'code' => $tenant->loan_receivable_account_code,
                    'name' => 'Loan receivable (placeholder)',
                    'type' => 'asset',
                    'is_control' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $tenant->id,
                    'code' => $tenant->interest_income_account_code,
                    'name' => 'Loan interest income (placeholder)',
                    'type' => 'income',
                    'is_control' => false,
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
                [
                    'tenant_id' => $tenant->id,
                    'code' => '5010',
                    'name' => 'General operating expenses',
                    'type' => 'expense',
                    'is_control' => false,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ], ['tenant_id', 'code'], ['name', 'type', 'is_control', 'is_active', 'updated_at']);
        }
    }
}
