<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Register printing as a separate action without granting it to existing accounts.
        DB::table('permissions')->insertOrIgnore([
            'name' => 'academy.certificates.print', 'guard_name' => 'web', 'label' => 'Generate and print certificates',
            'description' => null, 'permission_group_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Retain assigned grants, matching the existing permission catalog migrations.
    }
};
