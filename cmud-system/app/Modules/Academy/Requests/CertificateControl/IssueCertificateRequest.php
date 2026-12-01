<?php

namespace App\Modules\Academy\Requests\CertificateControl;

use Illuminate\Foundation\Http\FormRequest;

class IssueCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'certificate_number' => ['required', 'string', 'max:100'],
            'certificate_template_id' => ['sometimes', 'nullable', 'integer', 'exists:certificate_templates,id'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }
}
