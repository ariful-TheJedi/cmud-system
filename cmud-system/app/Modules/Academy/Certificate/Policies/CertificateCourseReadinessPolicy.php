<?php

namespace App\Modules\Academy\Certificate\Policies;

use App\Models\Academy\Course;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Keep certificate prerequisites inside the feature while catalog transactions own course changes. */
class CertificateCourseReadinessPolicy
{
    public function assertNewCourseSetup(string $status, bool $availableForEnrollment): void
    {
        if ($status === 'active' || $availableForEnrollment) {
            throw ValidationException::withMessages(['status' => 'Create the course as draft, add an active Academic or Main certificate template, then activate it.']);
        }
    }

    public function assertCanActivate(Course $course, bool $activating, bool $openingEnrollment): void
    {
        if (! $activating && ! $openingEnrollment) {
            return;
        }

        if (! $course->certificateTemplates()->where('category', 'academic')->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['status' => 'Add an active Academic or Main certificate template before making this course usable.']);
        }

        if (! $course->certificate_only) {
            return;
        }

        $stage = $course->stages()->where('is_active', true)->first();
        $hasAssignedBranches = ! Schema::hasTable('course_branch') || $course->branches()->exists();
        $validStage = $stage !== null
            && $course->stages()->where('is_active', true)->count() === 1
            && $stage->requires_exam
            && $stage->certificate_enabled
            && (int) $stage->duration_months === 0
            && ! $stage->subjects()->exists();

        if ((int) $course->duration_months !== 0
            || (int) $course->completion_period_months !== 0
            || $course->batches()->exists()
            || $course->priceVersions()->exists()
            || $course->subjects()->exists()
            || ! $hasAssignedBranches
            || ! $validStage) {
            throw ValidationException::withMessages([
                'certificate_only' => 'A certificate-only course needs assigned branches, one active exam and certificate stage, no modules, no batches, and no course price.',
            ]);
        }
    }
}
