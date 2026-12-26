<?php

namespace App\Modules\Report\Requests;

use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Foundation\Http\FormRequest;

/** Validate common branch, date-range, and pagination filters for reports. */
class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $branchId = $this->input('branch_id');

        return $user instanceof User
            && (! is_numeric($branchId) || BranchAccess::allows($user, (int) $branchId));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'branch_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:branches,id'],
            'from_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to_date' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $fromDate = $this->input('from_date');
                    if (filled($fromDate) && filled($value) && $value < $fromDate) {
                        $fail('The end date must be on or after the start date.');
                    }
                },
            ],
            'expense_head' => ['sometimes', 'nullable', 'string', 'max:255'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
