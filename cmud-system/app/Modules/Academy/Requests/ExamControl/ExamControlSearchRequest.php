<?php

namespace App\Modules\Academy\Requests\ExamControl;

use Illuminate\Foundation\Http\FormRequest;

class ExamControlSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'batch_id' => ['sometimes', 'nullable', 'integer', 'exists:batches,id'],
            'course_id' => ['sometimes', 'nullable', 'integer', 'exists:courses,id'],
            'student_id' => ['sometimes', 'nullable', 'integer', 'exists:students,id'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'exam_status' => ['sometimes', 'nullable', 'in:eligible,retake,passed'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
