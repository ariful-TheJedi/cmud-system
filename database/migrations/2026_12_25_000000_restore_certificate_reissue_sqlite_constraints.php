<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->createSqliteConstraints();
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('DROP TRIGGER IF EXISTS chk_certificate_reissue_status_insert');
        DB::statement('DROP TRIGGER IF EXISTS chk_certificate_reissue_status_update');
        DB::statement('DROP TRIGGER IF EXISTS chk_certificate_reissue_not_self_insert');
        DB::statement('DROP TRIGGER IF EXISTS chk_certificate_reissue_not_self_update');
    }

    private function createSqliteConstraints(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement("CREATE TRIGGER IF NOT EXISTS chk_certificate_reissue_status_insert BEFORE INSERT ON certificate_reissue_requests BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('requested','under_review','approved','rejected','processing','issued','delivered','cancelled') THEN RAISE(ABORT, 'invalid status') END; END");
        DB::statement("CREATE TRIGGER IF NOT EXISTS chk_certificate_reissue_status_update BEFORE UPDATE ON certificate_reissue_requests BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('requested','under_review','approved','rejected','processing','issued','delivered','cancelled') THEN RAISE(ABORT, 'invalid status') END; END");
        DB::statement("CREATE TRIGGER IF NOT EXISTS chk_certificate_reissue_not_self_insert BEFORE INSERT ON certificate_reissue_requests WHEN NEW.replacement_certificate_id IS NOT NULL AND NEW.replacement_certificate_id = NEW.original_certificate_id BEGIN SELECT RAISE(ABORT, 'certificate cannot replace itself'); END");
        DB::statement("CREATE TRIGGER IF NOT EXISTS chk_certificate_reissue_not_self_update BEFORE UPDATE ON certificate_reissue_requests WHEN NEW.replacement_certificate_id IS NOT NULL AND NEW.replacement_certificate_id = NEW.original_certificate_id BEGIN SELECT RAISE(ABORT, 'certificate cannot replace itself'); END");
    }
};
