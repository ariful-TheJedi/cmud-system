<?php

namespace App\Modules\Academy\Requests;

use App\Models\Academy\Course;
use App\Models\Academy\CourseStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $course = $this->route('course');
        $stage = $this->route('stage');
        $courseId = $course instanceof Course ? $course->id : null;
        $stageId = $stage instanceof CourseStage ? $stage->id : null;
        $certificateOnly = $course instanceof Course && $course->certificate_only;

        return [
            'code' => [
                $required,
                'string',
                'max:255',
                Rule::unique('course_stages', 'code')
                    ->where('course_id', $courseId)
                    ->ignore($stageId),
            ],
            'name' => [$required, 'string', 'max:255'],
            'sequence_number' => [$required, 'integer', 'min:1', 'max:65535'],
            'duration_months' => $certificateOnly
                ? [$required, 'integer', 'in:0']
                : [$required, 'integer', 'min:1', 'max:65535'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_mandatory' => ['sometimes', 'boolean'],
            'requires_exam' => ['sometimes', 'boolean'],
            'certificate_enabled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'subject_ids' => ['sometimes', 'array'],
            'subject_ids.*' => ['integer', 'distinct', 'exists:subjects,id'],
        ];
    }

    public function after(): array
    {
        $course = $this->route('course');
        if (! $course instanceof Course || ! $course->certificate_only) {
            return [];
        }

        return [function ($validator): void {
            if (! $this->boolean('requires_exam') || ! $this->boolean('certificate_enabled')) {
                $validator->errors()->add('certificate_enabled', 'Certificate-only course stages must require an exam and award a certificate.');
            }
            if ($this->input('subject_ids', []) !== []) {
                $validator->errors()->add('subject_ids', 'Certificate-only course stages cannot have modules.');
            }
        }];
    }
}
