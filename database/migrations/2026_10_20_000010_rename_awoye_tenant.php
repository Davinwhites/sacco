<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenants')
            ->where('code', 'ASIFIWE')
            ->where('name', 'ASIFIWE SACCO SOFTWARE')
            ->update([
                'name' => 'ANKOLE WOMEN AND YOUTH ENTREPRENEURS SACCO (AWOYE)',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('tenants')
            ->where('code', 'ASIFIWE')
            ->where('name', 'ANKOLE WOMEN AND YOUTH ENTREPRENEURS SACCO (AWOYE)')
            ->update([
                'name' => 'ASIFIWE SACCO SOFTWARE',
                'updated_at' => now(),
            ]);
    }
};
