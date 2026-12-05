<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('processing_fee_income_account_code', 20)->default('4030');
        });

        foreach (DB::table('tenants')->get(['id', 'processing_fee_income_account_code']) as $tenant) {
            DB::table('chart_of_accounts')->insertOrIgnore([
                'tenant_id' => $tenant->id,
                'code' => $tenant->processing_fee_income_account_code,
                'name' => 'Loan processing fee income',
                'type' => 'income',
                'is_control' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::create('processing_fee_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->string('loan_reference', 60);
            $table->string('reference', 60);
            $table->string('idempotency_key', 80);
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3);
            $table->date('business_date');
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('collected_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'reference']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique('journal_entry_id');
            $table->index(['tenant_id', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_fee_receipts');

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('processing_fee_income_account_code');
        });
    }
};
