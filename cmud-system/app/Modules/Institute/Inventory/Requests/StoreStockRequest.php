<?php

namespace App\Modules\Institute\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'stock_category_id' => ['nullable', 'integer', 'exists:stock_categories,id'],
            'item_code' => ['required', 'string', 'max:100', Rule::unique('stocks', 'item_code')->where('branch_id', $this->input('branch_id'))],
            'item_name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:50'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'starting_quantity' => ['nullable', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
