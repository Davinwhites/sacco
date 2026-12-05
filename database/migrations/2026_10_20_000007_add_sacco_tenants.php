<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TENANT_TABLES = [
        'chart_of_accounts',
        'fiscal_periods',
        'journal_entries',
        'journal_lines',
        'members',
        'savings_accounts',
        'savings_transactions',
        'audit_logs',
        'approval_requests',
        'loan_products',
        'loan_product_versions',
        'loan_applications',
        'guarantors',
        'loans',
        'loan_schedules',
        'loan_repayments',
        'repayment_allocations',
        'share_accounts',
        'share_transactions',
    ];

    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('location')->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('privacy_contact')->nullable();
            $table->char('currency', 3)->default('UGX');
            $table->string('cash_account_code', 20)->default('1010');
            $table->string('member_savings_account_code', 20)->default('2010');
            $table->string('loan_receivable_account_code', 20)->default('1300');
            $table->string('interest_income_account_code', 20)->default('4010');
            $table->string('penalties_income_account_code', 20)->default('4020');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('platform_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('reference')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
        });

        $now = now();
        $tenantId = DB::table('tenants')->insertGetId([
            'code' => 'ASIFIWE',
            'name' => 'ASIFIWE SACCO SOFTWARE',
            'location' => 'Mbarara, Uganda',
            'address' => 'Mbarara, Uganda',
            'phone' => '0771018311',
            'email' => 'ayesigadavin@gmail.com',
            'privacy_contact' => '0771018311 · ayesigadavin@gmail.com',
            'currency' => 'UGX',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->index(['tenant_id', 'role', 'is_active']);
        });
        DB::table('users')->whereNull('tenant_id')->update(['tenant_id' => $tenantId]);

        foreach (self::TENANT_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
                $table->index(['tenant_id', 'id']);
            });
            DB::table($tableName)->whereNull('tenant_id')->update(['tenant_id' => $tenantId]);
        }

        $this->makeTenantScopedUniqueKeys('members', 'member_no');
        $this->makeTenantScopedUniqueKeys('savings_accounts', 'account_no');
        $this->makeTenantScopedUniqueKeys('savings_transactions', 'reference', 'idempotency_key');
        $this->makeTenantScopedUniqueKeys('chart_of_accounts', 'code');
        $this->makeTenantScopedUniqueKeys('journal_entries', 'reference');
        $this->makeTenantScopedUniqueKeys('loans', 'loan_no');
        $this->makeTenantScopedUniqueKeys('loan_repayments', 'reference', 'idempotency_key');
        $this->makeTenantScopedUniqueKeys('share_transactions', 'reference', 'idempotency_key');
        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->dropUnique('approval_requests_idempotency_key_unique');
            $table->unique(['tenant_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        foreach ([
            ['approval_requests', ['approval_requests_tenant_id_idempotency_key_unique']],
            ['share_transactions', ['share_transactions_tenant_id_reference_unique', 'share_transactions_tenant_id_idempotency_key_unique']],
            ['loan_repayments', ['loan_repayments_tenant_id_reference_unique', 'loan_repayments_tenant_id_idempotency_key_unique']],
            ['loans', ['loans_tenant_id_loan_no_unique']],
            ['journal_entries', ['journal_entries_tenant_id_reference_unique']],
            ['chart_of_accounts', ['chart_of_accounts_tenant_id_code_unique']],
            ['savings_transactions', ['savings_transactions_tenant_id_reference_unique', 'savings_transactions_tenant_id_idempotency_key_unique']],
            ['savings_accounts', ['savings_accounts_tenant_id_account_no_unique']],
            ['members', ['members_tenant_id_member_no_unique']],
        ] as [$tableName, $indexes]) {
            Schema::table($tableName, function (Blueprint $table) use ($indexes): void {
                foreach ($indexes as $index) {
                    $table->dropUnique($index);
                }
            });
        }

        foreach (array_reverse(self::TENANT_TABLES) as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropIndex(['tenant_id', 'id']);
                $table->dropConstrainedForeignId('tenant_id');
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_tenant_id_role_is_active_index');
            $table->dropConstrainedForeignId('tenant_id');
        });

        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->unique('idempotency_key');
        });

        Schema::dropIfExists('tenants');
        Schema::dropIfExists('platform_audit_logs');
    }

    private function makeTenantScopedUniqueKeys(string $tableName, string ...$columns): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($tableName, $columns): void {
            foreach ($columns as $column) {
                $table->dropUnique("{$tableName}_{$column}_unique");
                $table->unique(['tenant_id', $column]);
            }
        });
    }
};
