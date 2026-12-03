<?php

namespace App\Modules\Finance\InstituteBillingControl\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInstituteBillingPriceRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['amount' => ['required', 'numeric', 'min:0'], 'unit_name' => ['required', 'string', 'max:100'], 'effective_from' => ['required', 'date'], 'branch_id' => ['nullable', 'integer', 'exists:branches,id'], 'notes' => ['nullable', 'string', 'max:5000']];
    }
}
