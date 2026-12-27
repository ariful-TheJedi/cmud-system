<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Modules\Academy\Certificate\Enums\CertificateStatus;
use Illuminate\Support\Facades\DB;

/** Own certificate lifecycle hooks invoked from enrollment transactions. */
class CertificateEnrollmentService
{
    public function initialize(Enrollment $enrollment, Student $student, Course $course): void
    {
        $template = $course->certificateTemplates()
            ->where('institute_id', $course->institute_id)
            ->where('category', 'academic')
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->first();

        // A course without its own active template remains enrollable without a certificate record.
        if ($template === null) {
            return;
        }

        $certificateStages = $course->stages()
            ->where('is_active', true)
            ->where('certificate_enabled', true)
            ->orderBy('sequence_number')
            ->get();

        if ($course->stages()->where('is_active', true)->exists()) {
            // Pre-create enrollment-linked placeholders only for semesters configured for certificates.
            foreach ($certificateStages as $stage) {
                $stageRecord = $enrollment->stageRecords()->where('course_stage_id', $stage->id)->first();
                if ($stageRecord !== null) {
                    $stageRecord->certificates()->firstOrCreate(
                        ['certificate_template_id' => $template->id],
                        [
                            'document_type' => $template->getRawOriginal('document_type'),
                            'recipient_name' => $student->full_name,
                            'course_title' => $course->name,
                            'status' => CertificateStatus::NotEligible->value,
                            'notes' => 'Certificate tracked for the configured semester of this enrollment.',
                        ],
                    );
                }
            }

            return;
        }

        $enrollment->certificates()->create([
            'document_type' => $template->getRawOriginal('document_type'),
            'certificate_template_id' => $template->id,
            'recipient_name' => $student->full_name,
            'course_title' => $course->name,
            'status' => CertificateStatus::NotEligible->value,
        ]);
    }

    /** @param array<int, int> $stageIds */
    public function deleteStageCertificates(array $stageIds): void
    {
        DB::table('certificates')->whereIn('student_stage_record_id', $stageIds)->delete();
    }

    public function deleteEnrollmentCertificates(Enrollment $enrollment): void
    {
        DB::table('certificates')->where('enrollment_id', $enrollment->id)->delete();
    }
}
