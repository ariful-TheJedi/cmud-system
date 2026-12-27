<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificates', function (Blueprint $table): void {
            // Snapshot the document type independently of later edits to its template.
            $table->string('document_type')->nullable();
        });
        // Preserve ambiguous legacy history: only uniquely identifiable owner/type rows are backfilled.
        $groups = DB::table('certificates as c')->join('certificate_templates as t', 't.id', '=', 'c.certificate_template_id')
            ->selectRaw('MIN(c.id) as certificate_id, t.document_type')
            ->groupBy('c.enrollment_id', 'c.student_stage_record_id', 't.document_type')->havingRaw('COUNT(*) = 1')->get();
        foreach ($groups as $group) {
            DB::table('certificates')->where('id', $group->certificate_id)->update(['document_type' => $group->document_type]);
        }
        DB::statement('CREATE UNIQUE INDEX certificates_enrollment_document_unique ON certificates (enrollment_id, document_type) WHERE enrollment_id IS NOT NULL AND document_type IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX certificates_stage_document_unique ON certificates (student_stage_record_id, document_type) WHERE student_stage_record_id IS NOT NULL AND document_type IS NOT NULL');
        $valid = "document_type IS NULL OR document_type IN ('academic', 'testimony', 'transcript', 'main', 'provisional')";
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE certificates ADD CONSTRAINT certificates_document_type_check CHECK ($valid)");
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement('CREATE TRIGGER certificates_document_type_'.strtolower($event)." BEFORE $event ON certificates WHEN NOT (".str_replace('document_type', 'NEW.document_type', $valid).") BEGIN SELECT RAISE(ABORT, 'invalid certificate document type'); END");
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS certificates_enrollment_document_unique');
        DB::statement('DROP INDEX IF EXISTS certificates_stage_document_unique');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE certificates DROP CONSTRAINT IF EXISTS certificates_document_type_check');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS certificates_document_type_insert');
            DB::statement('DROP TRIGGER IF EXISTS certificates_document_type_update');
        }
        Schema::table('certificates', fn (Blueprint $table) => $table->dropColumn('document_type'));
        // Preserve assigned permission grants, matching the existing permission migrations.
    }
};
