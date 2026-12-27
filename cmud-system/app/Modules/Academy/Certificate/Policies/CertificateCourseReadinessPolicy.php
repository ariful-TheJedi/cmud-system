<?php

namespace App\Modules\Academy\Certificate\Policies;

use App\Models\Academy\Course;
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
        if (($activating || $openingEnrollment) && ! $course->certificateTemplates()->where('category', 'academic')->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['status' => 'Add an active Academic or Main certificate template before making this course usable.']);
        }
    }
}
