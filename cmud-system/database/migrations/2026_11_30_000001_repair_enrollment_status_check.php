<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Restore the lifecycle values used by the enrollment service and enum. */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE enrollments DROP CONSTRAINT IF EXISTS chk_enrollments_status');
            DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_status CHECK (status IN ('pending_payment','enrolled','ongoing','on_hold','completed','discontinued','cancelled','expired'))");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS chk_enrollments_status_insert');
            DB::statement('DROP TRIGGER IF EXISTS chk_enrollments_status_update');

            foreach (['insert' => 'BEFORE INSERT', 'update' => 'BEFORE UPDATE'] as $suffix => $timing) {
                DB::statement("CREATE TRIGGER chk_enrollments_status_{$suffix} {$timing} ON enrollments BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('pending_payment','enrolled','ongoing','on_hold','completed','discontinued','cancelled','expired') THEN RAISE(ABORT, 'invalid enrollment status') END; END");
            }
        }
    }

    /** Restore the enrollment status values defined by the preceding migration. */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE enrollments DROP CONSTRAINT IF EXISTS chk_enrollments_status');
            DB::statement("ALTER TABLE enrollments ADD CONSTRAINT chk_enrollments_status CHECK (status IN ('pending_payment','enrolled','ongoing','on_hold','completed','discontinued','cancelled','expired'))");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS chk_enrollments_status_insert');
            DB::statement('DROP TRIGGER IF EXISTS chk_enrollments_status_update');

            foreach (['insert' => 'BEFORE INSERT', 'update' => 'BEFORE UPDATE'] as $suffix => $timing) {
                DB::statement("CREATE TRIGGER chk_enrollments_status_{$suffix} {$timing} ON enrollments BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('pending_payment','enrolled','ongoing','on_hold','completed','discontinued','cancelled','expired') THEN RAISE(ABORT, 'invalid enrollment status') END; END");
            }
        }
    }
};
