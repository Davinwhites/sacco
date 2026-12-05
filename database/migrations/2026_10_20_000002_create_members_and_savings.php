<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $t) {
            $t->id();
            $t->string('member_no', 30)->unique();
            $t->string('full_name');
            $t->string('phone', 30)->nullable()->index();
            $t->enum('status', ['active', 'suspended', 'closed'])->default('active');
            $t->date('joined_at');
            $t->timestamps();
        });
        Schema::create('savings_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('member_id')->constrained('members');
            $t->string('account_no', 30)->unique();
            $t->decimal('balance', 18, 2)->default(0); // changed only by SavingsService
            $t->enum('status', ['active', 'frozen', 'closed'])->default('active');
            $t->timestamps();
        });
        Schema::create('savings_transactions', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 60)->unique();
            $t->string('idempotency_key', 80)->unique();
            $t->foreignId('savings_account_id')->constrained('savings_accounts');
            $t->enum('type', ['deposit', 'withdrawal']);
            $t->decimal('amount', 18, 2);
            $t->char('currency', 3)->default('UGX');
            $t->date('business_date');
            $t->foreignId('journal_entry_id')->constrained('journal_entries');
            $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('savings_transactions'); // unique: a transaction can be reversed once
            $t->string('reason')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['savings_account_id', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_transactions');
        Schema::dropIfExists('savings_accounts');
        Schema::dropIfExists('members');
    }
};
