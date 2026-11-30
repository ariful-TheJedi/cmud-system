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
            'search' => ['required_without_all:course_id,batch_id,student_id', 'nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
