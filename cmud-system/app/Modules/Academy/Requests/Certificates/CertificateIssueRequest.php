<?php

namespace App\Modules\Academy\Requests\Certificates;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validates the operator-supplied fields for an enrollment-semester certificate issue. */
class CertificateIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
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
