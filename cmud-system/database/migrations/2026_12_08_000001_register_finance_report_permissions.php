<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Register dedicated opening permissions for the two finance report pages. */
    public function up(): void
    {
        $timestamp = now();

        DB::table('permissions')->insertOrIgnore([
            [
                'name' => 'finance.revenue.view',
                'guard_name' => 'web',
                'label' => 'View student revenue',
                'description' => 'Open the student revenue report.',
                'permission_group_id' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
            [
                'name' => 'finance.expenditure.view',
                'guard_name' => 'web',
                'label' => 'View institute expenditure',
                'description' => 'Open the institute expenditure report.',
                'permission_group_id' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ],
        ]);
    }

    /** Retain permission rows so rollback cannot erase assigned grants. */
    public function down(): void
    {
        // Security grants are deliberately preserved during rollbacks.
    }
};
