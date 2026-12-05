<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_email_unique');
            $table->unique(['tenant_id', 'email', 'role']);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->select('email')->groupBy('email')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore globally unique user emails while duplicate role-specific emails exist.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'email', 'role']);
            $table->unique('email');
        });
    }
};
