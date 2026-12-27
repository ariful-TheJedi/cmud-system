<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CertificatePlaceholderValuesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'stage_record_id' => ['nullable', 'integer', 'min:1'],
            'document_type' => ['required', Rule::enum(CertificateTemplateType::class)],
            'template_id' => ['required', 'integer', 'min:1'],
            'reissue_request_id' => ['nullable', 'integer', 'min:1'],
            'certificate_number' => ['nullable', 'string', 'max:100'],
            'issue_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
