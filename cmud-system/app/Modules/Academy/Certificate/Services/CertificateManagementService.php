<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Models\Security\AuditLog;
use App\Modules\Academy\Certificate\Enums\CertificateStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Calculates semester certificate eligibility and issues certificates in enrollment context. */
class CertificateManagementService
{
    /**
     * @param  array{eligible: bool, outstanding_requirements: array<int, string>}  $completion
     * @return array{eligible: bool, status: string, outstanding_requirements: array<int, string>, semester_certificates: array<int, array<string, mixed>>}
     */
    public function certificateEligibility(Enrollment $enrollment, array $completion): array
    {
        $enrollment->loadMissing('course:id,certificate_only');
        $certificateOnly = (bool) $enrollment->course?->certificate_only;
        $semesterCertificates = $this->stageEligibility($enrollment)['semesters'];
        if ($certificateOnly) {
            $specialStage = collect($semesterCertificates)->firstWhere('certificate_required', true);
            $eligible = $specialStage !== null && $specialStage['eligible'];

            return [
                'eligible' => $eligible,
                'status' => $eligible ? 'eligible' : 'not_eligible',
                'outstanding_requirements' => $eligible ? [] : ($specialStage['outstanding_requirements'] ?? ['The certificate stage is not configured.']),
                'semester_certificates' => $semesterCertificates,
            ];
        }

        $requirements = $completion['outstanding_requirements'];
        $enrollmentCompleted = $enrollment->getRawOriginal('status') === 'completed';

        if (! $enrollmentCompleted) {
            $requirements[] = 'The enrollment must be completed before a certificate can be issued.';
        }

        $eligible = $completion['eligible'] && $enrollmentCompleted;

        return [
            'eligible' => $eligible,
            'status' => $eligible ? 'eligible' : 'not_eligible',
            'outstanding_requirements' => $requirements,
            // Each configured semester is assessed independently of full-course completion.
            'semester_certificates' => $semesterCertificates,
        ];
    }

    /** @return array<string, mixed> */
    public function stageEligibility(Enrollment $enrollment): array
    {
        $enrollment->loadMissing(['student:id,full_name,is_admu', 'course:id,institute_id,name,code']);
        $stages = $enrollment->course->stages()
            ->where('is_active', true)
            ->orderBy('sequence_number')
            ->get();
        $stageRecords = $enrollment->stageRecords()
            ->with([
                'courseStage',
                'examRecords' => fn ($query) => $query->orderByDesc('attempt_number'),
                'certificates.certificateTemplate:id,is_active',
            ])
            ->get()
            ->keyBy('course_stage_id');
        $template = $this->activeTemplate($enrollment);

        return [
            'enrollment' => $this->enrollmentContext($enrollment),
            'semesters' => $stages->map(function ($courseStage) use ($stageRecords, $template, $enrollment): array {
                /** @var StudentStageRecord|null $record */
                $record = $stageRecords->get($courseStage->id);
                $existing = $record?->certificates->sortByDesc('id')->first();
                $templateAvailable = $existing->certificateTemplate->is_active
                    ?? ($template !== null);
                $requirements = [];

                if (! $courseStage->certificate_enabled) {
                    return [
                        'course_stage_id' => (int) $courseStage->id,
                        'stage_record_id' => $record?->id,
                        'name' => $courseStage->name,
                        'sequence_number' => (int) $courseStage->sequence_number,
                        'certificate_required' => false,
                        'eligible' => false,
                        'status' => 'not_required',
                        'outstanding_requirements' => [],
                        'certificate' => null,
                    ];
                }
                if ($this->requiresAdmuBadge($enrollment->course) && ! $enrollment->student->is_admu) {
                    $requirements[] = 'The student does not have the ADMU badge required for this course.';
                }
                if ($record === null) {
                    $requirements[] = 'Semester progress has not been recorded for this enrollment.';
                } elseif ($record->getRawOriginal('status') !== 'completed') {
                    $requirements[] = 'The semester must be completed first.';
                }

                if ($courseStage->requires_exam) {
                    $latestExam = $record?->examRecords->sortByDesc('attempt_number')->first();
                    if ($latestExam?->getRawOriginal('result_status') !== 'passed') {
                        $requirements[] = 'A passing exam result is required for this semester.';
                    }
                }
                if (! $templateAvailable) {
                    $requirements[] = 'No active certificate template is configured for this course.';
                }
                $alreadyIssued = $existing !== null
                    && in_array($existing->getRawOriginal('status'), [CertificateStatus::Issued->value, CertificateStatus::Delivered->value], true);
                if ($alreadyIssued) {
                    $requirements[] = 'A certificate has already been created for this semester.';
                }

                // Non-certificate semesters returned above; every row here is certificate-bearing.
                $eligible = ! $alreadyIssued && $requirements === [];

                return [
                    'course_stage_id' => (int) $courseStage->id,
                    'stage_record_id' => $record?->id,
                    'name' => $courseStage->name,
                    'sequence_number' => (int) $courseStage->sequence_number,
                    'certificate_required' => true,
                    'eligible' => $eligible,
                    'status' => $alreadyIssued
                        ? $existing->getRawOriginal('status')
                        : ($eligible ? 'eligible' : ($existing?->getRawOriginal('status') ?? 'not_eligible')),
                    'outstanding_requirements' => $requirements,
                    'certificate' => $existing === null ? null : [
                        'id' => $existing->id,
                        'certificate_number' => $existing->certificate_number,
                        'status' => $existing->getRawOriginal('status'),
                    ],
                ];
            })->values()->all(),
        ];
    }

    /** @param array{certificate_number?: string|null, issued_on?: string|null, notes?: string|null} $data
     * @return array<string, mixed>
     */
    public function issueForSemester(Enrollment $enrollment, StudentStageRecord $stageRecord, array $data): array
    {
        if ((int) $stageRecord->enrollment_id !== (int) $enrollment->id) {
            abort(404);
        }

        return DB::transaction(function () use ($enrollment, $stageRecord, $data): array {
            $enrollment->loadMissing(['student:id,full_name,is_admu', 'course:id,institute_id,name,code']);
            $lockedRecord = StudentStageRecord::query()
                ->whereKey($stageRecord->id)
                ->where('enrollment_id', $enrollment->id)
                ->with(['courseStage', 'examRecords' => fn ($query) => $query->orderByDesc('attempt_number')])
                ->lockForUpdate()
                ->firstOrFail();

            $courseStage = $lockedRecord->courseStage;
            if ((int) $courseStage->course_id !== (int) $enrollment->course_id) {
                abort(404);
            }
            $existing = $lockedRecord->certificates()->where(fn ($query) => $query->whereNull('document_type')->orWhereIn('document_type', ['academic', 'main']))->orderByDesc('id')->lockForUpdate()->first();
            if ($existing !== null
                && in_array($existing->getRawOriginal('status'), [CertificateStatus::Issued->value, CertificateStatus::Delivered->value], true)) {
                throw ValidationException::withMessages(['certificate' => 'A certificate has already been issued for this semester.']);
            }

            $existingTemplate = $existing?->certificateTemplate()->where('is_active', true)->first();
            $template = $existingTemplate ?? $this->activeTemplate($enrollment);
            $requirements = [];
            if (! $courseStage->certificate_enabled) {
                $requirements[] = 'This semester is not configured to award a certificate.';
            }
            if ($this->requiresAdmuBadge($enrollment->course) && ! $enrollment->student->is_admu) {
                $requirements[] = 'The student does not have the ADMU badge required for this course.';
            }
            if ($lockedRecord->getRawOriginal('status') !== 'completed') {
                $requirements[] = 'The semester must be completed first.';
            }
            if ($courseStage->requires_exam
                && $lockedRecord->examRecords->sortByDesc('attempt_number')->first()?->getRawOriginal('result_status') !== 'passed') {
                $requirements[] = 'A passing exam result is required for this semester.';
            }
            if ($template === null) {
                $requirements[] = 'No active certificate template is configured for this course.';
            }

            if ($requirements !== []) {
                throw ValidationException::withMessages(['certificate' => $requirements]);
            }

            $certificateFields = [
                'document_type' => $template->getRawOriginal('document_type'),
                'certificate_template_id' => $template->id,
                'certificate_number' => $data['certificate_number'] ?? $existing->certificate_number ?? $this->newCertificateNumber($enrollment, $courseStage->sequence_number),
                'recipient_name' => $enrollment->student->full_name,
                'course_title' => $enrollment->course->name,
                'issued_on' => $data['issued_on'] ?? now()->toDateString(),
                'status' => CertificateStatus::Issued->value,
                'printed_at' => null,
                'notes' => $data['notes'] ?? $existing?->notes,
            ];
            $previousStatus = $existing?->getRawOriginal('status');
            if ($existing !== null) {
                $existing->update($certificateFields);
                $certificate = $existing->refresh();
            } else {
                $certificate = $lockedRecord->certificates()->create($certificateFields);
            }

            AuditLog::query()->create([
                'actor_user_id' => auth()->id(), 'action' => 'certificate.issued',
                'description' => 'Staff recorded original certificate issuance through the legacy semester endpoint.',
                'subject_type' => $certificate->getMorphClass(), 'subject_id' => $certificate->id,
                'old_values' => $previousStatus === null ? null : ['status' => $previousStatus],
                'new_values' => $certificateFields,
            ]);

            return [
                'enrollment' => $this->enrollmentContext($enrollment),
                'semester' => [
                    'course_stage_id' => (int) $courseStage->id,
                    'stage_record_id' => (int) $lockedRecord->id,
                    'name' => $courseStage->name,
                    'sequence_number' => (int) $courseStage->sequence_number,
                ],
                'certificate' => $certificate->fresh()->load('certificateTemplate:id,name'),
            ];
        });
    }

    private function activeTemplate(Enrollment $enrollment): ?CertificateTemplate
    {
        $enrollment->loadMissing('course:id,institute_id,name');

        return $enrollment->course->certificateTemplates()
            ->where('institute_id', $enrollment->course->institute_id)
            ->where('category', 'academic')
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->first();
    }

    private function requiresAdmuBadge(Course $course): bool
    {
        $normalizedCourseCode = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $course->code))) ?? '';

        return str_starts_with($normalizedCourseCode, 'ADMU');
    }

    /** Include the enrollment identifiers with every semester certificate workflow response.
     * @return array<string, mixed>
     */
    private function enrollmentContext(Enrollment $enrollment): array
    {
        return [
            'id' => (int) $enrollment->id,
            'enrollment_code' => $enrollment->enrollment_code,
            'student' => [
                'id' => (int) $enrollment->student_id,
                'name' => $enrollment->student->full_name,
            ],
            'course' => [
                'id' => (int) $enrollment->course_id,
                'name' => $enrollment->course->name,
            ],
        ];
    }

    private function newCertificateNumber(Enrollment $enrollment, int $sequence): string
    {
        return sprintf('CERT-%s-S%02d-%s', $enrollment->id, $sequence, Str::upper(Str::random(8)));
    }
}
