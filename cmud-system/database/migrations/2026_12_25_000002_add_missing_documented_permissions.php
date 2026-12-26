<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'academy.enrollment_management.view' => 'Open enrollment management',
            'academy.enrollments.delete' => 'Delete a safe pending enrollment',
            'finance.revenue.view' => 'View student revenue reports',
            'finance.expenditure.view' => 'View institute expenditure reports',
        ];
        $timestamp = now();
        $rows = [];

        foreach ($permissions as $name => $label) {
            $rows[] = [
                'name' => $name,
                'guard_name' => 'web',
                'label' => $label,
                'description' => null,
                'permission_group_id' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        DB::table('permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        // Keep permissions and any user grants if this migration is rolled back.
    }
};
