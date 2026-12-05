<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extends Laravel's default users table. Roles are validated against App\Domain\Security\PermissionMatrix.
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 30)->nullable()->index();      // null role = no access (deny by default)
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_login_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->string('action', 80)->index();
            $t->string('subject_type', 80)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('reference', 80)->nullable()->index();
            $t->string('reason')->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();       // append-only: no updated_at
            $t->index(['subject_type', 'subject_id']);
        });
        Schema::create('approval_requests', function (Blueprint $t) {
            $t->id();
            $t->string('type', 40);                          // e.g. withdrawal, loan, reversal, manual_journal
            $t->string('subject_type', 80);
            $t->unsignedBigInteger('subject_id');
            $t->decimal('amount', 18, 2)->default(0);
            $t->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $t->unsignedBigInteger('requested_by');
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->string('decision_reason')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('audit_logs');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'is_active', 'last_login_at']));
    }
};
