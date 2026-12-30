<?php

namespace App\Modules\Academy\Requests;

use App\Enums\Academy\CourseStatus;
use App\Models\Academy\Course;
use App\Models\Institute\Branch;
use App\Modules\Institute\Policies\SingleInstitutePolicy;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CourseRequest extends FormRequest
{
    /** Supply the configured institute when the client omits system-wide context. */
    protected function prepareForValidation(): void
    {
        if ($this->input('institute_id') === null) {
            $this->merge(['institute_id' => app(InstituteProfile::class)->id()]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $routeCourse = $this->route('course');
        $course = $routeCourse instanceof Course ? $routeCourse : null;
        $certificateOnly = $this->boolean('certificate_only', (bool) ($course?->certificate_only ?? false));
        $singleInstituteId = app(SingleInstitutePolicy::class)->currentId();

        return [
            'institute_id' => [$required, 'integer', 'exists:institutes,id', Rule::in($singleInstituteId === null ? [] : [$singleInstituteId])],
            'code' => [$required, 'string', 'max:255', Rule::unique('courses', 'code')->ignore($course?->id)],
            'name' => [$required, 'string', 'max:255'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string'],
            'duration_months' => $certificateOnly
                ? [$required, 'integer', 'in:0']
                : [$required, 'integer', 'min:1', 'max:65535'],
            'completion_period_months' => $certificateOnly
                ? [$required, 'integer', 'in:0']
                : [$required, 'integer', 'min:1', 'max:65535'],
            'course_mode' => [$required, Rule::in(['online', 'offline', 'dual'])],
            'status' => [$required, Rule::enum(CourseStatus::class)],
            'structure_type' => ['sometimes', Rule::in(['single', 'semesters'])],
            'single_requires_exam' => ['sometimes', 'boolean'],
            'is_available_for_enrollment' => ['sometimes', 'boolean'],
            'certificate_only' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'subject_ids' => ['sometimes', 'array'],
            'subject_ids.*' => ['integer', 'distinct', 'exists:subjects,id'],
            'branch_ids' => ['sometimes', 'array'],
            'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
        ];
    }

    /** @return array<int, \Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $routeCourse = $this->route('course');
                $course = $routeCourse instanceof Course ? $routeCourse : null;
                $duration = $this->input('duration_months', $course?->duration_months);
                $completionPeriod = $this->input('completion_period_months', $course?->completion_period_months);
                $certificateOnly = $this->boolean('certificate_only', (bool) ($course?->certificate_only ?? false));
                $instituteId = $this->input('institute_id', $routeCourse instanceof Course ? $routeCourse->institute_id : null);
                $branchIds = $this->input('branch_ids', []);
                if ($instituteId !== null && is_array($branchIds) && $branchIds !== []) {
                    $validBranchCount = Branch::query()
                        ->whereIn('id', $branchIds)
                        ->where('institute_id', $instituteId)
                        ->count();
                    if ($validBranchCount !== count($branchIds)) {
                        $validator->errors()->add('branch_ids', 'Every selected branch must belong to the course institute.');
                    }
                }

                if (! $certificateOnly && is_numeric($duration) && is_numeric($completionPeriod)
                    && (int) $completionPeriod <= (int) $duration) {
                    $validator->errors()->add(
                        'completion_period_months',
                        'Course validity must be longer than the standard course duration.',
                    );
                }
            },
        ];
    }
}
