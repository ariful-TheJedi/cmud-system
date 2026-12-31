<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Restore academic status constraints after SQLite table rebuilds can discard triggers. */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE student_stage_records DROP CONSTRAINT IF EXISTS chk_student_stage_records_status');
            DB::statement("ALTER TABLE student_stage_records ADD CONSTRAINT chk_student_stage_records_status CHECK (status IN ('pending','ongoing','on_hold','completed','failed','incomplete'))");
            DB::statement('ALTER TABLE exam_records DROP CONSTRAINT IF EXISTS chk_exam_records_attempt_status');
            DB::statement("ALTER TABLE exam_records ADD CONSTRAINT chk_exam_records_attempt_status CHECK (attempt_status IN ('scheduled','appeared','absent','cancelled'))");
            DB::statement('ALTER TABLE exam_records DROP CONSTRAINT IF EXISTS chk_exam_records_result_status');
            DB::statement("ALTER TABLE exam_records ADD CONSTRAINT chk_exam_records_result_status CHECK (result_status IN ('pending','passed','failed','incomplete'))");
            DB::statement('ALTER TABLE certificates DROP CONSTRAINT IF EXISTS chk_certificates_status');
            DB::statement("ALTER TABLE certificates ADD CONSTRAINT chk_certificates_status CHECK (status IN ('not_eligible','eligibility_pending','pending','processing','ready','issued','delivered'))");

            return;
        }

        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        // Recreate these triggers explicitly: SQLite table rebuilds may silently remove them.
        foreach ([
            'chk_student_stage_records_status_insert',
            'chk_student_stage_records_status_update',
            'chk_exam_records_status_insert',
            'chk_exam_records_status_update',
            'chk_exam_records_result_insert',
            'chk_exam_records_result_update',
            'chk_certificates_status_insert',
            'chk_certificates_status_update',
        ] as $trigger) {
            DB::statement("DROP TRIGGER IF EXISTS {$trigger}");
        }

        DB::statement("CREATE TRIGGER chk_student_stage_records_status_insert BEFORE INSERT ON student_stage_records BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('pending','ongoing','on_hold','completed','failed','incomplete') THEN RAISE(ABORT, 'invalid stage status') END; END");
        DB::statement("CREATE TRIGGER chk_student_stage_records_status_update BEFORE UPDATE ON student_stage_records BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('pending','ongoing','on_hold','completed','failed','incomplete') THEN RAISE(ABORT, 'invalid stage status') END; END");
        DB::statement("CREATE TRIGGER chk_exam_records_status_insert BEFORE INSERT ON exam_records BEGIN SELECT CASE WHEN NEW.attempt_status IS NULL OR NEW.attempt_status NOT IN ('scheduled','appeared','absent','cancelled') THEN RAISE(ABORT, 'invalid attempt status') END; END");
        DB::statement("CREATE TRIGGER chk_exam_records_status_update BEFORE UPDATE ON exam_records BEGIN SELECT CASE WHEN NEW.attempt_status IS NULL OR NEW.attempt_status NOT IN ('scheduled','appeared','absent','cancelled') THEN RAISE(ABORT, 'invalid attempt status') END; END");
        DB::statement("CREATE TRIGGER chk_exam_records_result_insert BEFORE INSERT ON exam_records BEGIN SELECT CASE WHEN NEW.result_status IS NULL OR NEW.result_status NOT IN ('pending','passed','failed','incomplete') THEN RAISE(ABORT, 'invalid result status') END; END");
        DB::statement("CREATE TRIGGER chk_exam_records_result_update BEFORE UPDATE ON exam_records BEGIN SELECT CASE WHEN NEW.result_status IS NULL OR NEW.result_status NOT IN ('pending','passed','failed','incomplete') THEN RAISE(ABORT, 'invalid result status') END; END");
        DB::statement("CREATE TRIGGER chk_certificates_status_insert BEFORE INSERT ON certificates BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('not_eligible','eligibility_pending','pending','processing','ready','issued','delivered') THEN RAISE(ABORT, 'invalid certificate status') END; END");
        DB::statement("CREATE TRIGGER chk_certificates_status_update BEFORE UPDATE ON certificates BEGIN SELECT CASE WHEN NEW.status IS NULL OR NEW.status NOT IN ('not_eligible','eligibility_pending','pending','processing','ready','issued','delivered') THEN RAISE(ABORT, 'invalid certificate status') END; END");
    }

    /** Keep established constraints in place even if this repair migration is rolled back. */
    public function down(): void
    {
        // The restored constraints are existing data-integrity rules; rollback must retain them.
    }
};
