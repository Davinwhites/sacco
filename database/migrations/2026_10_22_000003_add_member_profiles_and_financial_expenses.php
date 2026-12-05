<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->text('national_id_number')->nullable();
            $table->string('occupation')->nullable();
            $table->string('location')->nullable();
            $table->string('next_of_kin_name')->nullable();
            $table->string('next_of_kin_phone', 30)->nullable();
            $table->string('next_of_kin_relationship', 80)->nullable();
            $table->string('photo_path')->nullable();
        });

        Schema::table('loan_product_versions', function (Blueprint $table): void {
            $table->string('payment_frequency', 12)->default('monthly');
            $table->decimal('pricing_principal', 18, 2)->nullable();
            $table->decimal('target_payment_amount', 18, 2)->nullable();
            $table->unsignedSmallInteger('pricing_instalments')->nullable();
        });

        Schema::create('operating_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 60);
            $table->string('reason', 500);
            $table->decimal('amount', 18, 2);
            $table->date('business_date');
            $table->foreignId('journal_entry_id')->constrained('journal_entries');
            $table->foreignId('expense_account_id')->constrained('chart_of_accounts');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operating_expenses');

        Schema::table('loan_product_versions', function (Blueprint $table): void {
            $table->dropColumn(['payment_frequency', 'pricing_principal', 'target_payment_amount', 'pricing_instalments']);
        });

        Schema::table('members', function (Blueprint $table): void {
            $table->dropColumn([
                'national_id_number',
                'occupation',
                'location',
                'next_of_kin_name',
                'next_of_kin_phone',
                'next_of_kin_relationship',
                'photo_path',
            ]);
        });
    }
};
