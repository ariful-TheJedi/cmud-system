<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->boolean('certificate_only')->default(false)->after('is_available_for_enrollment');
        });

        Schema::table('student_stage_records', function (Blueprint $table): void {
            $table->unsignedBigInteger('batch_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('student_stage_records')->whereNull('batch_id')->exists()) {
            throw new RuntimeException('Cannot remove certificate-only support while a student stage has no batch.');
        }

        Schema::table('student_stage_records', function (Blueprint $table): void {
            $table->unsignedBigInteger('batch_id')->nullable(false)->change();
        });

        Schema::table('courses', function (Blueprint $table): void {
            $table->dropColumn('certificate_only');
        });
    }
};
