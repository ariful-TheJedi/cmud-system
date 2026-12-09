<?php

namespace App\Modules\Academy\Requests\ClassRoutine;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared validation for creating and replacing a weekly class routine. */
abstract class ClassRoutineRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route middleware authenticates callers; action permissions are configured separately.
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'routine_type' => ['required', Rule::in(['course', 'all_classes'])],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*' => ['required', 'array'],
            'entries.*.id' => ['required', 'integer', 'min:1'],
            'entries.*.date' => ['required', 'date_format:Y-m-d'],
            'entries.*.routine_type' => ['required', Rule::in(['course', 'all_classes'])],
            'entries.*.course_name' => ['required', 'string', 'max:255'],
            'entries.*.class_topic' => ['required', 'string', 'max:255'],
            'entries.*.theory' => ['nullable', 'array'],
            'entries.*.practical' => ['nullable', 'array'],
            ...$this->portionRules('theory'),
            ...$this->portionRules('practical'),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function portionRules(string $portion): array
    {
        $rules = [];
        foreach (['room_number', 'teacher', 'patient'] as $field) {
            $rules["entries.*.{$portion}.{$field}"] = ['sometimes', 'nullable', 'string', 'max:255'];
        }

        foreach (['start_time', 'end_time'] as $field) {
            $rules["entries.*.{$portion}.{$field}"] = ['sometimes', 'nullable', 'date_format:H:i'];
        }

        return $rules;
    }
}
