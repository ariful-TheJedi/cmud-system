<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null ownership denotes the shared catalog; existing institute-owned items stay intact.
        Schema::table('student_expense_types', function (Blueprint $table): void {
            $table->foreignId('institute_id')->nullable()->change();
        });
        DB::statement('CREATE UNIQUE INDEX student_expense_shared_code_unique ON student_expense_types (LOWER(code)) WHERE institute_id IS NULL');
    }

    public function down(): void
    {
        // Never silently delete shared items or assign their bills to an arbitrary institute.
        if (DB::table('student_expense_types')->whereNull('institute_id')->exists()) {
            throw new RuntimeException('Assign shared expense types to an institute before reversing this migration.');
        }
        DB::statement('DROP INDEX student_expense_shared_code_unique');
        Schema::table('student_expense_types', function (Blueprint $table): void {
            $table->foreignId('institute_id')->nullable(false)->change();
        });
    }
};
