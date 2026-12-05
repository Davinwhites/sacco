<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_products', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        // Versioned terms: edits create a new version; existing loans keep the version they were approved under.
        Schema::create('loan_product_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('loan_product_id')->constrained('loan_products');
            $t->unsignedInteger('version');
            $t->decimal('min_amount', 18, 2);
            $t->decimal('max_amount', 18, 2);
            $t->decimal('annual_rate_percent', 9, 4);
            $t->enum('interest_method', ['flat', 'reducing']);
            $t->enum('frequency', ['monthly', 'weekly']);
            $t->unsignedSmallInteger('max_instalments');
            $t->json('fee_rules')->nullable();
            $t->json('allocation_order');                    // e.g. ["fees","penalties","interest","principal"]
            $t->unsignedTinyInteger('rounding_scale')->default(2);
            $t->date('effective_from');
            $t->timestamps();
            $t->unique(['loan_product_id', 'version']);
        });
        Schema::create('loan_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('member_id')->constrained('members');
            $t->foreignId('loan_product_version_id')->constrained('loan_product_versions');
            $t->decimal('amount', 18, 2);
            $t->unsignedSmallInteger('instalments');
            $t->enum('status', ['draft', 'pending_approval', 'approved', 'rejected', 'disbursed'])->default('draft');
            $t->unsignedBigInteger('prepared_by');
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamps();
            $t->index(['member_id', 'status']);
        });
        Schema::create('guarantors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('loan_application_id')->constrained('loan_applications');
            $t->foreignId('guarantor_member_id')->constrained('members');
            $t->decimal('amount_guaranteed', 18, 2);
            $t->timestamps();
            $t->unique(['loan_application_id', 'guarantor_member_id']);
        });
        Schema::create('loans', function (Blueprint $t) {
            $t->id();
            $t->string('loan_no', 30)->unique();
            $t->foreignId('loan_application_id')->unique()->constrained('loan_applications');
            $t->foreignId('member_id')->constrained('members');
            $t->decimal('principal', 18, 2);
            $t->decimal('principal_outstanding', 18, 2);     // changed only by LoanService
            $t->enum('status', ['active', 'settled', 'written_off'])->default('active');
            $t->foreignId('disbursement_journal_id')->constrained('journal_entries');
            $t->date('disbursed_on');
            $t->timestamps();
        });
        Schema::create('loan_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('loan_id')->constrained('loans');
            $t->unsignedSmallInteger('instalment_no');
            $t->date('due_date');
            $t->decimal('principal_due', 18, 2);
            $t->decimal('interest_due', 18, 2);
            $t->decimal('principal_paid', 18, 2)->default(0);
            $t->decimal('interest_paid', 18, 2)->default(0);
            $t->unique(['loan_id', 'instalment_no']);
            $t->index(['loan_id', 'due_date']);
        });
        Schema::create('loan_repayments', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 60)->unique();
            $t->string('idempotency_key', 80)->unique();
            $t->foreignId('loan_id')->constrained('loans');
            $t->decimal('amount', 18, 2);
            $t->date('business_date');
            $t->foreignId('journal_entry_id')->constrained('journal_entries');
            $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('loan_repayments');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('repayment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('loan_repayment_id')->constrained('loan_repayments');
            $t->enum('component', ['fees', 'penalties', 'interest', 'principal', 'overpayment']);
            $t->decimal('amount', 18, 2);
        });
        // Shares are kept separate from savings (blueprint section 3).
        Schema::create('share_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('member_id')->unique()->constrained('members');
            $t->unsignedBigInteger('units')->default(0);
            $t->decimal('balance', 18, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('share_transactions', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 60)->unique();
            $t->string('idempotency_key', 80)->unique();
            $t->foreignId('share_account_id')->constrained('share_accounts');
            $t->enum('type', ['purchase', 'transfer_out', 'transfer_in', 'reversal']);
            $t->decimal('amount', 18, 2);
            $t->date('business_date');
            $t->foreignId('journal_entry_id')->constrained('journal_entries');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['share_transactions', 'share_accounts', 'repayment_allocations', 'loan_repayments', 'loan_schedules', 'loans', 'guarantors', 'loan_applications', 'loan_product_versions', 'loan_products'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
