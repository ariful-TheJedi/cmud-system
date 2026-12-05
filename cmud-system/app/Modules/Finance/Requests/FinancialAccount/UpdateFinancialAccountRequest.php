<?php

namespace App\Modules\Finance\Requests\FinancialAccount;

use App\Models\Finance\FinancialAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate editable account details while preserving institute ownership. */
class UpdateFinancialAccountRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var FinancialAccount $account */
        $account = $this->route('financialAccount');

        return [
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'code' => ['required', 'string', 'max:255', Rule::unique('financial_accounts', 'code')->ignore($account->id)],
            'name' => ['required', 'string', 'max:255'],
            'account_type' => ['required', Rule::in(['bank', 'mobile_money', 'cash', 'other'])],
            'provider_name' => ['nullable', 'string', 'max:255'],
            'account_holder_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'bank_branch_name' => ['nullable', 'string', 'max:255'],
            'routing_number' => ['nullable', 'string', 'max:255'],
            'currency_code' => ['required', 'string', 'size:3'],
            'opening_balance' => ['required', 'numeric', 'min:0'],
            'opening_balance_as_of' => ['required', 'date'],
            'is_active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
