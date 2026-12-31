<?php

namespace App\Modules\Finance\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One request handles the small expense catalog's item, price, and approval forms. */
class StudentExpenseControlRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'description', 'notes'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $action = $this->route()->getActionMethod();
        $rules = [];
        if (in_array($action, ['store', 'update'], true)) {
            $rules = [
                'name' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:2000'],
                'is_active' => ['required', 'boolean'],
            ];
        }
        if (in_array($action, ['store', 'storePrice', 'updatePrice'], true)) {
            $rules += [
                'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
                'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::today('Asia/Dhaka')->toDateString()],
                'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
                'status' => ['required', Rule::in(['draft', 'approved'])],
                'notes' => ['nullable', 'string', 'max:2000'],
            ];
        }

        // Codes, ownership, and approval identity are always decided on the server.
        return $rules + array_fill_keys(['code', 'institute_id', 'branch_id', 'course_id', 'course_stage_id', 'approved_by', 'approved_at', 'version_number'], ['prohibited']);
    }
}
