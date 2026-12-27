<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropClassificationConstraint();
        // Rename the existing value in place; template IDs, files and references remain untouched.
        DB::table('certificate_templates')->where('document_type', 'academic_certificate')->update(['document_type' => 'academic']);
        $this->defaultType('academic');
        $this->addClassificationConstraint("((category = 'academic' AND document_type IN ('academic', 'main')) OR (category = 'extended' AND document_type IN ('testimony', 'transcript', 'provisional'))) AND (is_default = false OR (category = 'academic' AND is_active = true AND course_id IS NOT NULL))");
    }

    public function down(): void
    {
        $this->dropClassificationConstraint();
        // The old schema has one primary type, so both newer primary values map back to it.
        DB::table('certificate_templates')->whereIn('document_type', ['academic', 'main'])->update(['document_type' => 'academic_certificate']);
        $this->defaultType('academic_certificate');
        $this->addClassificationConstraint("((category = 'academic' AND document_type = 'academic_certificate') OR (category = 'extended' AND document_type IN ('testimony', 'transcript', 'provisional'))) AND (is_default = false OR (category = 'academic' AND is_active = true AND course_id IS NOT NULL))");
    }

    private function defaultType(string $value): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE certificate_templates ALTER COLUMN document_type SET DEFAULT '$value'");
        } else {
            // SQLite's table rebuild cannot round-trip partial indexes: preserve the WHERE clause explicitly.
            DB::statement('DROP INDEX IF EXISTS certificate_templates_active_default_unique');
            Schema::table('certificate_templates', fn (Blueprint $table) => $table->string('document_type')->default($value)->change());
            DB::statement("CREATE UNIQUE INDEX certificate_templates_active_default_unique ON certificate_templates (course_id) WHERE is_active = true AND is_default = true AND category = 'academic' AND course_id IS NOT NULL");
        }
    }

    private function dropClassificationConstraint(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE certificate_templates DROP CONSTRAINT IF EXISTS certificate_templates_classification_check');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS certificate_templates_classification_insert');
            DB::statement('DROP TRIGGER IF EXISTS certificate_templates_classification_update');
        }
    }

    private function addClassificationConstraint(string $valid): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE certificate_templates ADD CONSTRAINT certificate_templates_classification_check CHECK ($valid)");
        } elseif (DB::getDriverName() === 'sqlite') {
            $valid = preg_replace('/\b(category|document_type|is_default|is_active|course_id)\b/', 'NEW.$1', $valid);
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement('CREATE TRIGGER certificate_templates_classification_'.strtolower($event)." BEFORE $event ON certificate_templates WHEN NOT ($valid) BEGIN SELECT RAISE(ABORT, 'invalid certificate template classification'); END");
            }
        }
    }
};
