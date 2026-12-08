<?php

namespace App\Modules\Academy\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EnrollmentAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        $enrollment = $this->route('enrollment');

        return [
            'enrollment_code' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('enrollments', 'enrollment_code')->ignore($enrollment?->id)],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'enrollment_date' => ['sometimes', 'date'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
