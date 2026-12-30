<?php

namespace App\Modules\Academy\Policies;

use App\Models\Academy\Enrollment;
use App\Models\Academy\Course;
use App\Models\Academy\Student;
use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Validation\ValidationException;

/** Shared invariants for creation, reassignment, and enrollment status changes. */
class EnrollmentIntegrityPolicy
{
    public const SEAT_STATUSES = ['pending_payment', 'enrolled', 'ongoing', 'on_hold'];

    /** Return courses whose current validity window blocks this student from enrolling again. */
    public function unavailableCourseIds(Student $student): array
    {
        return Enrollment::query()
            ->where('student_id', $student->id)
            ->where(function ($query): void {
                $query->whereHas('course', fn ($course) => $course->where('certificate_only', true))
                    ->orWhere(function ($standardCourse): void {
                        $standardCourse->whereIn('status', self::SEAT_STATUSES)
                            ->whereDate('completion_deadline_on', '>=', now()->toDateString());
                    });
            })
            ->distinct()
            ->orderBy('course_id')
            ->pluck('course_id')
            ->map(static fn ($courseId): int => (int) $courseId)
            ->all();
    }

    /** The caller holds the student row lock so competing writes cannot pass together. */
    public function assertCourseAvailable(Student $student, int $courseId, ?int $exceptEnrollmentId = null): void
    {
        $certificateOnly = (bool) Course::query()->whereKey($courseId)->value('certificate_only');
        $query = Enrollment::query()->where('student_id', $student->id)->where('course_id', $courseId);
        if (! $certificateOnly) {
            $query->whereIn('enrollments.status', self::SEAT_STATUSES)
                ->whereDate('completion_deadline_on', '>=', now()->toDateString());
        }

        $unfinished = $query
            ->when($exceptEnrollmentId !== null, fn ($query) => $query->whereKeyNot($exceptEnrollmentId))
            ->exists();
        if ($unfinished) {
            throw ValidationException::withMessages([
                'course_id' => $certificateOnly
                    ? 'The student already has an enrollment in this certificate-only course.'
                    : 'The student already has an active enrollment in this course within its validity period.',
            ]);
        }
    }

    /** Direct internal service calls may have no actor; HTTP mutation routes require authentication. */
    public function assertActorBranch(int $branchId): void
    {
        $actor = auth()->user();
        if ($actor instanceof User && ! BranchAccess::allows($actor, $branchId)) {
            abort(403, 'You can only manage enrollments in your assigned branch.');
        }
    }

    public function assertStudentEligible(Student $student): void
    {
        if (! in_array($student->getRawOriginal('status'), ['registered', 'active'], true)) {
            throw ValidationException::withMessages(['student' => 'The student is not eligible for enrollment.']);
        }
    }
}
