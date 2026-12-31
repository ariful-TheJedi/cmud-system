<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateCertificateDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'stage_record_id' => ['nullable', 'integer', 'min:1'],
            'documents' => ['required', 'array', 'list', 'min:1', 'max:5'],
            'documents.*' => ['required', 'array:document_type,template_id,reissue_request_id,certificate_number,issue_date,placeholder_values'],
            'documents.*.document_type' => ['required', Rule::enum(CertificateTemplateType::class), 'distinct:strict'],
            'documents.*.template_id' => ['required', 'integer', 'min:1'],
            'documents.*.reissue_request_id' => ['nullable', 'integer', 'min:1'],
            'documents.*.certificate_number' => ['nullable', 'string', 'max:100'],
            'documents.*.issue_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'documents.*.placeholder_values' => ['sometimes', 'array', 'max:100'],
            'documents.*.placeholder_values.*' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
