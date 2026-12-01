<?php

namespace App\Modules\Academy\Requests\Certificates;

use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Modules\Academy\Services\CertificateControl\CertificateAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validates the operator-supplied fields for an enrollment-semester certificate issue. */
class CertificateIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enrollment = $this->route('enrollment');
        $stage = $this->route('stageRecord');
        if ($this->user() === null || ! $enrollment instanceof Enrollment || ! $stage instanceof StudentStageRecord) {
            return false;
        }
        // Reject inaccessible records before uniqueness validation can reveal their existence.
        $access = app(CertificateAccessService::class);
        $enrollment = $access->enrollment((int) $enrollment->id, $this->user());
        $access->stage($enrollment, (int) $stage->id);

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'certificate_number' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('certificates', 'certificate_number')],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }
}
