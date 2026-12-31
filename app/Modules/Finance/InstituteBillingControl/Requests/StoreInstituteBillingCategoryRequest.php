<?php

namespace App\Modules\Finance\InstituteBillingControl\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInstituteBillingCategoryRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:100'], 'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000']];
    }
}
