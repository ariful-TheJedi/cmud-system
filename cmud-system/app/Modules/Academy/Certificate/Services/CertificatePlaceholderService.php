<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CertificatePlaceholderService
{
    /** @param list<string> $tokens
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function values(Enrollment $enrollment, ?StudentStageRecord $stage, ?Certificate $certificate, ?CertificateReissueRequest $reissue, CertificateTemplate $template, array $tokens, array $input, string $field): array
    {
        $enrollment->loadMissing(['student', 'course', 'batch', 'branch']);
        $student = $enrollment->student;
        $date = static fn ($value): string => $value ? Carbon::parse($value)->format('d F Y') : '';
        $number = $certificate?->certificate_number ?: ($input['certificate_number'] ?? '');
        $issued = $reissue?->reissued_at ?? $certificate?->issued_on ?? ($input['issue_date'] ?? null);
        // Only these explicit sources may be read. Metadata is never evaluated as code or an arbitrary model path.
        $values = [
            // Certificates identify the course enrollment; retain legacy student-ID tokens for uploaded templates.
            'student_name' => $student->full_name, 'student_id' => $enrollment->enrollment_code, 'student_code' => $enrollment->enrollment_code,
            'name' => $student->full_name, 'id' => $enrollment->enrollment_code,
            'bmdc_number' => $student->bmdc_number ?? '', 'bmdc' => $student->bmdc_number ?? '',
            'father_name' => $student->father_name ?? '', 'mother_name' => $student->mother_name ?? '',
            'date_of_birth' => $date($student->date_of_birth), 'qualification' => $student->qualification ?? '',
            'graduation_year' => (string) ($student->graduation_year ?? ''),
            'enrollment_id' => $enrollment->enrollment_code, 'enrollment_code' => $enrollment->enrollment_code,
            'enrollment_record_id' => (string) $enrollment->id,
            'enrollment_date' => $date($enrollment->enrollment_date), 'starts_on' => $date($enrollment->starts_on),
            'expected_completion_on' => $date($enrollment->expected_completion_on), 'completed_on' => $date($enrollment->completed_on),
            'course_name' => $enrollment->course->name, 'course_code' => $enrollment->course->code,
            'batch_name' => $enrollment->batch?->name ?? '', 'branch_name' => $enrollment->branch?->name ?? '',
            'institute_name' => app(InstituteProfile::class)->requireCurrent()->name,
            'certificate_number' => $number, 'issue_date' => $date($issued), 'issued_on' => $date($issued),
            'reissued_on' => $date($reissue?->reissued_at), 'semester_name' => $stage?->courseStage?->name ?? '',
            'exam_result' => $stage?->latestExam?->getRawOriginal('result_status') ?? '',
        ];
        $aliases = [
            'student.name' => 'student_name', 'student.full_name' => 'student_name', 'student.id' => 'enrollment_id', 'student.student_id' => 'enrollment_id', 'student.code' => 'student_code', 'student.student_code' => 'student_code',
            'student.bmdc_number' => 'bmdc_number', 'student.father_name' => 'father_name', 'student.mother_name' => 'mother_name', 'student.date_of_birth' => 'date_of_birth',
            'student.qualification' => 'qualification', 'student.graduation_year' => 'graduation_year',
            'course.name' => 'course_name', 'course.code' => 'course_code', 'batch.name' => 'batch_name', 'branch.name' => 'branch_name', 'institute.name' => 'institute_name',
            'enrollment.id' => 'enrollment_record_id', 'enrollment.code' => 'enrollment_code', 'enrollment.enrollment_code' => 'enrollment_code',
            'enrollment.enrollment_date' => 'enrollment_date', 'enrollment.starts_on' => 'starts_on', 'enrollment.completed_on' => 'completed_on',
            'enrollment.expected_completion_on' => 'expected_completion_on', 'certificate.number' => 'certificate_number',
            'certificate.certificate_number' => 'certificate_number', 'certificate.issued_on' => 'issue_date', 'semester.name' => 'semester_name',
        ];
        $definitions = collect($template->placeholders ?? [])->keyBy('key');
        $allowed = array_unique([...$tokens, ...$definitions->keys()->all()]);
        $overrides = $input['placeholder_values'] ?? [];
        if (array_diff(array_keys($overrides), $allowed) !== []) {
            throw ValidationException::withMessages([$field.'.placeholder_values' => 'Only placeholders belonging to this selected template may be edited.']);
        }
        $result = [];
        foreach ($allowed as $token) {
            $definition = $definitions->get($token, []);
            $source = trim($definition['value_source'] ?? '') ?: $token;
            $key = $aliases[$source] ?? $source;
            // Overrides are plain document text, never evaluated as code or written back to source records.
            // Keep an explicitly cleared value blank, including fields marked required in older templates.
            $result[$token] = array_key_exists($token, $overrides)
                ? (string) ($overrides[$token] ?? '')
                : (string) ($values[$key] ?? '');
        }

        return $result;
    }
}
