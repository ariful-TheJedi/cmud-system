<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use Illuminate\Validation\ValidationException;

/** Read the existing lifecycle; printing does not introduce any delivery or reissue states. */
class CertificatePrintEligibilityService
{
    /** Preview may precede issuance; printing must follow this document's issuance. */
    public function printReason(Enrollment $enrollment, ?StudentStageRecord $stage, ?Certificate $certificate, ?CertificateReissueRequest $reissue): ?string
    {
        $reason = $this->reason($enrollment, $stage, $certificate, $reissue);
        if ($reason !== null) {
            return $reason;
        }
        if ($reissue === null && $certificate?->getRawOriginal('status') !== 'issued') {
            return 'Issue this certificate type before printing it.';
        }

        return null;
    }

    public function reason(Enrollment $enrollment, ?StudentStageRecord $stage, ?Certificate $certificate, ?CertificateReissueRequest $reissue): ?string
    {
        if ($reissue !== null) {
            if ($certificate === null || (int) $reissue->original_certificate_id !== (int) $certificate->id) {
                return 'The reissue does not belong to this certificate.';
            }
            if ($certificate->getRawOriginal('status') !== 'delivered') {
                return 'Reissue printing requires the original delivered certificate.';
            }
            if ($reissue->getRawOriginal('status') !== 'issued' || $reissue->reissued_at === null || $reissue->delivery()->exists()) {
                return 'Record reissuance through the existing approval workflow before printing; delivered reissues cannot be printed again.';
            }

            return null;
        }
        if ($certificate !== null) {
            if ($certificate->getRawOriginal('status') === 'delivered' || $certificate->delivered_at !== null || $certificate->deliveries()->whereNull('certificate_reissue_request_id')->exists()) {
                return 'This document has been delivered. Use its reissue workflow.';
            }
            if ($certificate->getRawOriginal('status') === 'issued') {
                return null;
            }
        }
        if ($stage !== null) {
            $stage->loadMissing(['courseStage', 'latestExam']);
            if (! $stage->courseStage->is_active) {
                return 'The selected semester is inactive.';
            }
            if ($stage->latestExam?->getRawOriginal('result_status') !== 'passed') {
                return 'The latest exam attempt must be passed before printing.';
            }

            return null;
        }

        return $enrollment->getRawOriginal('status') === 'completed' ? null : 'Complete this enrollment, or select an eligible semester.';
    }

    public function assertAllowed(Enrollment $enrollment, ?StudentStageRecord $stage, ?Certificate $certificate, ?CertificateReissueRequest $reissue, string $field = 'document'): void
    {
        if (($reason = $this->reason($enrollment, $stage, $certificate, $reissue)) !== null) {
            throw ValidationException::withMessages([$field => $reason]);
        }
    }
}
