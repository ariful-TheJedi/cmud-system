<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Enforce one institute row at the PostgreSQL database boundary. */
    public function up(): void
    {
        $instituteCount = DB::table('institutes')->count();
        if ($instituteCount > 1) {
            throw new RuntimeException(
                'Cannot enforce the single-institute rule while multiple institute records exist. Reconcile them before applying this migration.',
            );
        }

        // A unique constant expression permits one row and prevents concurrent duplicate inserts.
        DB::statement('CREATE UNIQUE INDEX institutes_singleton_row_unique ON institutes ((true))');
    }

    /** Remove the one-row constraint if the deployment changes to multi-institute mode. */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS institutes_singleton_row_unique');
    }
};
