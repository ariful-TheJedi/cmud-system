<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Student;
use Illuminate\Database\Eloquent\Collection;

/** Certificate data consumed by the shared student communication workflows. */
class CertificateCommunicationService
{
    /** @return array<int, array<string, mixed>> */
    public function contactSummary(Student $student): array
    {
        return Certificate::query()
            ->whereHas('enrollment', fn ($query) => $query->where('student_id', $student->id))
            ->with('certificateTemplate:id,name')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Certificate $certificate): array => [
                'id' => $certificate->id,
                'enrollment_id' => $certificate->enrollment_id,
                'certificate_number' => $certificate->certificate_number,
                'name' => $certificate->certificateTemplate?->name,
                'status' => $certificate->getRawOriginal('status'),
            ])
            ->all();
    }

    /** @return Collection<int, Certificate> */
    public function awaitingNotification(Student $student): Collection
    {
        return Certificate::query()
            ->whereHas('enrollment', fn ($query) => $query->where('student_id', $student->id))
            ->whereIn('status', ['processing', 'ready', 'issued'])
            ->with('enrollment:id,student_id,enrollment_code')
            ->get();
    }

    /** @return array{key: string, message: string, data: array{certificate_status: string}} */
    public function notification(Certificate $certificate): array
    {
        $status = (string) $certificate->getRawOriginal('status');

        return [
            'key' => 'certificate:'.$certificate->id.':'.$status,
            'message' => 'Certificate '.$certificate->certificate_number.' is '.$status.'.',
            'data' => ['certificate_status' => $status],
        ];
    }
}
