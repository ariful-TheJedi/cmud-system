<?php

namespace App\Modules\Finance\MobileBanking\Bkash;

use Illuminate\Foundation\Http\FormRequest;

/** Validate the transaction details supplied for server-side bKash verification. */
class BkashPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Finance permission middleware on the route controls access to verification.
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'trx_id' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
        ];
    }
}
