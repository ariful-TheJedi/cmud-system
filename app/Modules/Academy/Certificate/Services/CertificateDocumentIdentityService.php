<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CertificateDocumentIdentityService
{
    /** @return Builder<Certificate> */
    public function scope(Enrollment $enrollment, ?StudentStageRecord $stage): Builder
    {
        return Certificate::query()->where(function (Builder $query) use ($enrollment, $stage): void {
            $query->where('enrollment_id', $enrollment->id);
            if ($stage !== null) {
                $query->orWhere('student_stage_record_id', $stage->id);
            }
        });
    }

    public function find(Enrollment $enrollment, ?StudentStageRecord $stage, string $type, bool $lock = false): ?Certificate
    {
        // The explicitly selected semester takes precedence; never reparent course-level records.
        return $this->scope($enrollment, $stage)->where('document_type', $type)
            ->orderByRaw('CASE WHEN student_stage_record_id IS NOT NULL THEN 0 ELSE 1 END')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function template(Enrollment $enrollment, int $id, string $type): CertificateTemplate
    {
        $template = CertificateTemplate::query()->where('course_id', $enrollment->course_id)
            ->where('institute_id', $enrollment->course->institute_id)->where('document_type', $type)
            ->where('is_active', true)->findOrFail($id);
        if (! Storage::disk('local')->exists($template->template_file_path)) {
            throw ValidationException::withMessages(['template_id' => 'The uploaded '.CertificateTemplateType::from($type)->label().' template file is missing. Upload or replace it before generating this certificate.']);
        }

        return $template;
    }

    public function assign(Certificate $certificate, string $type): Certificate
    {
        return DB::transaction(function () use ($certificate, $type): Certificate {
            // HTTP callers already hold the normal enrollment/stage/certificate locks.
            if ($certificate->document_type !== null && $certificate->document_type !== $type) {
                throw ValidationException::withMessages(['document_type' => 'The document type is already fixed for this certificate.']);
            }
            $owner = Certificate::query()->whereKeyNot($certificate->id)->where('document_type', $type);
            $certificate->enrollment_id !== null
                ? $owner->where('enrollment_id', $certificate->enrollment_id)
                : $owner->where('student_stage_record_id', $certificate->student_stage_record_id);
            if ($owner->exists()) {
                throw ValidationException::withMessages(['document_type' => 'Another certificate already tracks this document type. Resolve the legacy history before assigning it.']);
            }
            $linkedType = $certificate->certificateTemplate?->getRawOriginal('document_type');
            if ($linkedType !== null && $linkedType !== $type) {
                throw ValidationException::withMessages(['document_type' => 'Choose the type of the existing linked template.']);
            }
            CertificateTemplateType::from($type);
            $certificate->update(['document_type' => $type]);

            return $certificate->refresh();
        });
    }
}
