<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Add enrollment deletion to the permission catalog without changing existing grants. */
    public function up(): void
    {
        $timestamp = now();
        DB::table('permissions')->insertOrIgnore([
            [
                'name' => 'dashboard.view',
                'guard_name' => 'web',
                'label' => 'View dashboard',
                'description' => 'Open the institute dashboard and view its metrics.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'name' => 'academy.enrollment_management.view',
                'guard_name' => 'web',
                'label' => 'View enrollment management',
                'description' => 'Open the enrollment management workspace and list enrollment records.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'name' => 'academy.enrollments.delete',
                'guard_name' => 'web',
                'label' => 'Delete an enrollment',
                'description' => 'Delete an enrollment only when it has no linked tuition payment record.',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);
    }

    /** Keep the permission row so rollback cannot erase user grants. */
    public function down(): void
    {
        // Permission grants are security records and are intentionally retained.
    }
};
