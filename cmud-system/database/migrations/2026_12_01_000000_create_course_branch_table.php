<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Create explicit course availability by branch and preserve current offerings. */
    public function up(): void
    {
        Schema::create('course_branch', function (Blueprint $table): void {
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->timestamps();

            // One assignment per pair; the primary key also indexes course lookups.
            $table->primary(['course_id', 'branch_id']);
            // Branch screens need to find every course assigned to a branch efficiently.
            $table->index(['branch_id', 'course_id'], 'course_branch_branch_course_index');
        });

        // Existing batch offerings become explicit course availability assignments.
        DB::table('batches')
            ->join('courses', 'courses.id', '=', 'batches.course_id')
            ->join('branches', 'branches.id', '=', 'batches.branch_id')
            ->whereColumn('branches.institute_id', 'courses.institute_id')
            ->select(['batches.course_id', 'batches.branch_id'])
            ->distinct()
            ->orderBy('batches.course_id')
            ->orderBy('batches.branch_id')
            ->chunk(500, static function ($assignments): void {
                $timestamp = now();
                $rows = $assignments->map(static fn (object $assignment): array => [
                    'course_id' => $assignment->course_id,
                    'branch_id' => $assignment->branch_id,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])->all();

                if ($rows !== []) {
                    DB::table('course_branch')->insertOrIgnore($rows);
                }
            });
    }

    /** Remove explicit course availability assignments. */
    public function down(): void
    {
        Schema::dropIfExists('course_branch');
    }
};
