<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privileged_login_challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('code_hash');
            $table->char('user_agent_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'expires_at']);
        });

        Schema::table('loan_applications', function (Blueprint $table): void {
            $table->unsignedBigInteger('disbursement_decided_by')->nullable();
            $table->timestamp('disbursement_decided_at')->nullable();
            $table->text('disbursement_decision_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('loan_applications', function (Blueprint $table): void {
            $table->dropColumn([
                'disbursement_decided_by',
                'disbursement_decided_at',
                'disbursement_decision_reason',
            ]);
        });

        Schema::dropIfExists('privileged_login_challenges');
    }
};
