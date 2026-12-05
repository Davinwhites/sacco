<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loan_applications', function (Blueprint $table): void {
            $table->text('reason')->nullable();
            $table->date('requested_due_date')->nullable();
            $table->decimal('quoted_total', 18, 2)->nullable();
            $table->decimal('quoted_interest', 18, 2)->nullable();
            $table->json('quote_schedule')->nullable();
            $table->text('decision_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('loan_applications', function (Blueprint $table): void {
            $table->dropColumn([
                'reason',
                'requested_due_date',
                'quoted_total',
                'quoted_interest',
                'quote_schedule',
                'decision_reason',
            ]);
        });
    }
};
