<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_product_versions', function (Blueprint $table): void {
            $table->date('expected_repayment_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('loan_product_versions', function (Blueprint $table): void {
            $table->dropColumn('expected_repayment_date');
        });
    }
};
