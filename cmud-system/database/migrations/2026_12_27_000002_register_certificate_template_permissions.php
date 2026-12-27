<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Add action grants without granting new privileges to existing users.
        foreach (['upload', 'update', 'replace', 'delete', 'manage_default', 'change_status'] as $action) {
            DB::table('permissions')->insertOrIgnore([
                'name' => 'academy.certificate_templates.'.$action,
                'guard_name' => 'web',
                'label' => ucfirst(str_replace('_', ' ', $action)).' certificate templates',
                'description' => null,
                'permission_group_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Retain permissions and any user grants, matching the existing permission catalog migration.
    }
};
