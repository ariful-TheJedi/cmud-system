<?php

namespace App\Modules\Institute\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockMovementRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'movement_type' => ['required', Rule::in(['add', 'remove', 'transfer'])],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'destination_branch_id' => ['required_if:movement_type,transfer', 'nullable', 'integer', 'exists:branches,id'],
            'reason' => ['required', 'string', 'max:255'],
            'movement_date' => ['nullable', 'date'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
