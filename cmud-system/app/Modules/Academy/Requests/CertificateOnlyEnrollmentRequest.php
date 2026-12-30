<?php

namespace App\Modules\Academy\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a staff assignment into a no-fee, no-batch certificate-only course. */
class CertificateOnlyEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'enrollment_code' => ['required', 'string', 'max:100', Rule::unique('enrollments', 'enrollment_code')],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'enrollment_date' => ['required', 'date'],
        ];
    }
}
