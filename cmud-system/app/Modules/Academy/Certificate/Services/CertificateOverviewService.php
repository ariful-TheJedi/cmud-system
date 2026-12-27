<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class CertificateOverviewService
{
    /** @return array<int, array<string, mixed>> */
    public function forEnrollment(Enrollment $enrollment): array
    {
        return $this->formatCertificates(
            Certificate::query()
                ->where(fn ($query) => $query
                    ->where('enrollment_id', $enrollment->id)
                    ->orWhereHas('studentStageRecord', fn ($stageRecords) => $stageRecords->where('enrollment_id', $enrollment->id)))
                ->with([
                    'certificateTemplate:id,name',
                    'enrollment:id,enrollment_code,student_id,course_id',
                    'studentStageRecord:id,enrollment_id,course_stage_id',
                    'studentStageRecord.enrollment:id,enrollment_code,student_id,course_id',
                    'studentStageRecord.courseStage:id,name,sequence_number',
                    'reissueRequests.replacementCertificate:id,certificate_number,status',
                ])
                ->orderBy('id')
                ->get(),
            true,
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function forStudent(Student $student): array
    {
        $certificates = Certificate::query()
            ->where(fn ($query) => $query
                ->whereHas('enrollment', fn ($enrollments) => $enrollments->where('student_id', $student->id))
                ->orWhereHas('studentStageRecord.enrollment', fn ($enrollments) => $enrollments->where('student_id', $student->id)))
            ->with([
                'certificateTemplate:id,name',
                'enrollment:id,enrollment_code,course_id',
                'studentStageRecord:id,enrollment_id,course_stage_id',
                'studentStageRecord.enrollment:id,enrollment_code,student_id,course_id',
                'studentStageRecord.courseStage:id,name,sequence_number',
                'reissueRequests.replacementCertificate:id,certificate_number,status',
            ])
            ->orderByDesc('id')
            ->get();

        return $this->formatCertificates($certificates, true);
    }

    /** @return array<string, mixed> */
    public function find(Certificate $certificate): array
    {
        $certificate->load([
            'certificateTemplate:id,name',
            'enrollment:id,enrollment_code,student_id,course_id',
            'studentStageRecord:id,enrollment_id,course_stage_id',
            'studentStageRecord.enrollment:id,enrollment_code,student_id,course_id',
            'studentStageRecord.courseStage:id,name,sequence_number',
            'reissueRequests.replacementCertificate:id,certificate_number,status',
        ]);

        return $this->formatCertificate($certificate, true);
    }

    /**
     * @param  Collection<int, Certificate>  $certificates
     * @return array<int, array<string, mixed>>
     */
    private function formatCertificates(Collection $certificates, bool $includeEnrollment = false): array
    {
        return $certificates
            ->map(fn (Certificate $certificate): array => $this->formatCertificate($certificate, $includeEnrollment))
            ->all();
    }

    /** @return array<string, mixed> */
    private function formatCertificate(Certificate $certificate, bool $includeEnrollment): array
    {
        $data = [
            'id' => $certificate->id,
            'certificate_number' => $certificate->certificate_number,
            'name' => $certificate->certificateTemplate?->name,
            'recipient_name' => $certificate->recipient_name,
            'course_title' => $certificate->course_title,
            'status' => $certificate->getRawOriginal('status'),
            'issued_on' => $certificate->getRawOriginal('issued_on'),
            'certificate_file_path' => $certificate->certificate_file_path,
            'printed_at' => $this->formatDateTime($certificate->getRawOriginal('printed_at')),
            'delivered_at' => $this->formatDateTime($certificate->getRawOriginal('delivered_at')),
            'received_by' => $certificate->received_by,
            'delivery_method' => $certificate->delivery_method,
            'delivery_reference' => $certificate->delivery_reference,
            'reissue_history' => $certificate->reissueRequests
                ->sortBy('requested_at')
                ->values()
                ->map(fn (CertificateReissueRequest $request): array => [
                    'id' => $request->id,
                    'status' => $request->getRawOriginal('status'),
                    'reason' => $request->reason,
                    'requested_at' => $request->getRawOriginal('requested_at') === null
                        ? null
                        : Carbon::parse((string) $request->getRawOriginal('requested_at'))->toIso8601String(),
                    'decision_at' => $request->getRawOriginal('decision_at') === null
                        ? null
                        : Carbon::parse((string) $request->getRawOriginal('decision_at'))->toIso8601String(),
                    'decision_note' => $request->decision_note,
                    'replacement_certificate' => $request->replacementCertificate ? [
                        'id' => $request->replacementCertificate->id,
                        'certificate_number' => $request->replacementCertificate->certificate_number,
                        'status' => $request->replacementCertificate->getRawOriginal('status'),
                    ] : null,
                ])
                ->all(),
        ];

        if ($includeEnrollment) {
            $enrollment = $certificate->enrollment ?? $certificate->studentStageRecord?->enrollment;
            $data['enrollment'] = $enrollment ? [
                'id' => $enrollment->id,
                'enrollment_code' => $enrollment->enrollment_code,
                'course_id' => $enrollment->course_id,
            ] : null;
            $data['semester'] = $certificate->studentStageRecord ? [
                'stage_record_id' => $certificate->studentStageRecord->id,
                'course_stage_id' => $certificate->studentStageRecord->course_stage_id,
                'name' => $certificate->studentStageRecord->courseStage?->name,
                'sequence_number' => $certificate->studentStageRecord->courseStage?->sequence_number,
            ] : null;
        }

        return $data;
    }

    private function formatDateTime(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse((string) $value)->toIso8601String();
    }
}
