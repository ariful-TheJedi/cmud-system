<?php

namespace App\Modules\Academy\Requests;

use App\Enums\Academy\CourseStatus;
use App\Models\Academy\Course;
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
        $singleInstituteId = app(SingleInstitutePolicy::class)->currentId();

        return [
            'institute_id' => [$required, 'integer', 'exists:institutes,id', Rule::in($singleInstituteId === null ? [] : [$singleInstituteId])],
            'code' => [$required, 'string', 'max:255', Rule::unique('courses', 'code')->ignore($course?->id)],
            'name' => [$required, 'string', 'max:255'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string'],
            'duration_months' => [$required, 'integer', 'min:1', 'max:65535'],
            'completion_period_months' => [$required, 'integer', 'min:1', 'max:65535'],
            'course_mode' => [$required, Rule::in(['online', 'offline', 'dual'])],
            'status' => [$required, Rule::enum(CourseStatus::class)],
            'is_available_for_enrollment' => ['sometimes', 'boolean'],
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
                $duration = $this->input('duration_months');
                $completionPeriod = $this->input('completion_period_months');
                $routeCourse = $this->route('course');
                $instituteId = $this->input('institute_id', $routeCourse instanceof Course ? $routeCourse->institute_id : null);
                $branchIds = $this->input('branch_ids', []);
                if ($instituteId !== null && is_array($branchIds) && $branchIds !== []) {
                    $validBranchCount = \App\Models\Institute\Branch::query()
                        ->whereIn('id', $branchIds)
                        ->where('institute_id', $instituteId)
                        ->count();
                    if ($validBranchCount !== count($branchIds)) {
                        $validator->errors()->add('branch_ids', 'Every selected branch must belong to the course institute.');
                    }
                }

                if ($duration !== null && $completionPeriod !== null
                    && (int) $completionPeriod < (int) $duration) {
                    $validator->errors()->add(
                        'completion_period_months',
                        'The permitted completion period must not be shorter than the standard course duration.',
                    );
                }
            },
        ];
    }
}
