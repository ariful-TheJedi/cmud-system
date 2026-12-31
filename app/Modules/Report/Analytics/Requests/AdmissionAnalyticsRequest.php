<?php

namespace App\Modules\Report\Analytics\Requests;

use App\Models\Institute\Branch;
use App\Models\Security\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate the filters used by the admission analytics report. */
class AdmissionAnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'period' => ['required', Rule::in(['weekly', 'monthly', 'yearly', 'all'])],
            'branch_id' => [
                'sometimes',
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === 'all' || $value === null || $value === '') {
                        return;
                    }
                    if (! is_scalar($value) || ! ctype_digit((string) $value) || ! Branch::query()->whereKey((int) $value)->exists()) {
                        $fail('Choose a valid branch.');
                    }
                },
            ],
        ];
    }
}
