<?php

namespace App\Modules\Academy\Requests\CertificateControl;

use Illuminate\Foundation\Http\FormRequest;

class RecordCertificateDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],
            'received_by' => ['required', 'string', 'max:255'],
            'delivery_method' => ['required', 'string', 'max:50'],
            'delivery_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }
}
