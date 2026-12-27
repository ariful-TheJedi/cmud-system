<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'certificate_number' => ['required', 'string', 'max:100'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'document_type' => ['sometimes', Rule::enum(CertificateTemplateType::class)],
            'template_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'certificate_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
