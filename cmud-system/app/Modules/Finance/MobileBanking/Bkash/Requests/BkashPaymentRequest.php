<?php

namespace App\Modules\Finance\MobileBanking\Bkash\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Validate future requests that start or verify a bKash payment. */
class BkashPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization policy will follow the application's finance access rules.
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        // Define gateway-specific validation when its request contract is approved.
        return [];
    }
}
