<?php

namespace App\Modules\Institute\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAssetRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'asset_category_id' => ['required', 'integer', 'exists:asset_categories,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'asset_code' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_cost' => ['required', 'numeric', 'min:0'],
            'unit' => ['required', 'string', 'max:50'],
            'warranty_expires_on' => ['nullable', 'date'],
            'condition' => ['required', 'string', 'max:100'],
            'status' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
