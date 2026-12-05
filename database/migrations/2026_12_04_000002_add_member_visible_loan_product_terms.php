<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_product_versions', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->decimal('annual_penalty_rate_percent', 9, 4)->nullable();
            $table->unsignedSmallInteger('compulsory_guarantors')->nullable();
            $table->boolean('requires_crb')->nullable();
            $table->boolean('disburse_to_phone')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('loan_product_versions', function (Blueprint $table): void {
            $table->dropColumn([
                'description',
                'annual_penalty_rate_percent',
                'compulsory_guarantors',
                'requires_crb',
                'disburse_to_phone',
            ]);
        });
    }
};
