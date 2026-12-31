<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Academy\StudentStageRecord;
use App\Models\Security\User;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use App\Support\Access\BranchAccess;
use Illuminate\Database\Eloquent\Builder;

/** Apply institute and branch ownership before reading or changing certificate records. */
class CertificateAccessService
{
    public function __construct(private readonly InstituteProfile $institute) {}

    /**
     * @param  Builder<Enrollment>  $query
     * @return Builder<Enrollment>
     */
    public function scopeEnrollments(Builder $query, User $user): Builder
    {
        $branches = BranchAccess::ids($user);

        return $query->whereHas('course', fn (Builder $course) => $course->where('institute_id', $this->institute->id() ?? 0))
            ->when($branches !== null, fn (Builder $enrollment) => $enrollment->whereIn('branch_id', $branches));
    }

    public function enrollment(int $id, User $user, bool $lock = false): Enrollment
    {
        $enrollment = $this->scopeEnrollments(Enrollment::query(), $user)->findOrFail($id);
        if ($lock) {
            // Match enrollment and finance writers: student, enrollment, stage, then certificate.
            Student::query()->whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            $enrollment = $this->scopeEnrollments(Enrollment::query(), $user)->lockForUpdate()->findOrFail($id);
        }

        return $enrollment;
    }

    public function stage(Enrollment $enrollment, int $id, bool $lock = false): StudentStageRecord
    {
        return StudentStageRecord::query()->where('enrollment_id', $enrollment->id)
            ->whereHas('courseStage', fn (Builder $stage) => $stage->where('course_id', $enrollment->course_id))
            ->when($lock, fn (Builder $stage) => $stage->lockForUpdate())->findOrFail($id);
    }

    public function certificate(int $id, User $user, bool $lock = false): Certificate
    {
        return Certificate::query()->where(function (Builder $certificate) use ($user): void {
            $certificate->whereHas('enrollment', fn (Builder $enrollment) => $this->scopeEnrollments($enrollment, $user))
                ->orWhereHas('studentStageRecord.enrollment', fn (Builder $enrollment) => $this->scopeEnrollments($enrollment, $user));
        })->when($lock, fn (Builder $certificate) => $certificate->lockForUpdate())->findOrFail($id);
    }

    public function owner(Certificate $certificate, User $user): Enrollment
    {
        $id = $certificate->enrollment_id ?? $certificate->studentStageRecord()->value('enrollment_id');

        return $this->enrollment((int) $id, $user);
    }

    public function lockCertificate(int $id, User $user): Certificate
    {
        $certificate = $this->certificate($id, $user);
        $owner = $this->owner($certificate, $user);
        $this->enrollment((int) $owner->id, $user, true);
        if ($certificate->student_stage_record_id !== null) {
            $this->stage($owner, (int) $certificate->student_stage_record_id, true);
        }

        return $this->certificate($id, $user, true);
    }
}
