<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_templates', function (Blueprint $table): void {
            // Existing templates remain academic; defaults are explicitly chosen by staff.
            $table->string('category')->default('academic');
            $table->string('document_type')->default('academic_certificate');
            $table->json('placeholders')->nullable();
            $table->boolean('is_default')->default(false);
        });

        DB::statement("CREATE UNIQUE INDEX certificate_templates_active_default_unique ON certificate_templates (course_id) WHERE is_active = true AND is_default = true AND category = 'academic' AND course_id IS NOT NULL");
        $valid = "((category = 'academic' AND document_type = 'academic_certificate') OR (category = 'extended' AND document_type IN ('testimony', 'transcript', 'provisional'))) AND (is_default = false OR (category = 'academic' AND is_active = true AND course_id IS NOT NULL))";
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE certificate_templates ADD CONSTRAINT certificate_templates_classification_check CHECK ($valid)");
        } elseif (DB::getDriverName() === 'sqlite') {
            // SQLite uses equivalent triggers because adding a CHECK requires rebuilding the table.
            $valid = preg_replace('/\b(category|document_type|is_default|is_active|course_id)\b/', 'NEW.$1', $valid);
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement('CREATE TRIGGER certificate_templates_classification_'.strtolower($event)." BEFORE $event ON certificate_templates WHEN NOT ($valid) BEGIN SELECT RAISE(ABORT, 'invalid certificate template classification'); END");
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS certificate_templates_active_default_unique');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE certificate_templates DROP CONSTRAINT IF EXISTS certificate_templates_classification_check');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS certificate_templates_classification_insert');
            DB::statement('DROP TRIGGER IF EXISTS certificate_templates_classification_update');
        }
        Schema::table('certificate_templates', fn (Blueprint $table) => $table->dropColumn(['category', 'document_type', 'placeholders', 'is_default']));
    }
};
