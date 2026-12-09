<?php

namespace App\Modules\Academy\Requests\ClassRoutine;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate optional filters for the weekly routine archive. */
class IndexClassRoutineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'routine_type' => ['sometimes', Rule::in(['course', 'all_classes'])],
            'status' => ['sometimes', Rule::in(['draft', 'published'])],
        ];
    }
}
