<?php

namespace App\Modules\Institute\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssetMovementRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'movement_type' => ['required', Rule::in(['transfer', 'retire'])],
            'destination_branch_id' => ['required_if:movement_type,transfer', 'nullable', 'integer', 'exists:branches,id'],
            'destination_room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'reason' => ['required', 'string', 'max:255'],
            'movement_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
