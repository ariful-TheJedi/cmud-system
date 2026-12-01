<?php

namespace App\Modules\Academy\Requests\CertificateControl;

use Illuminate\Foundation\Http\FormRequest;

class CreateCertificateReissueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:10000'],
            'requested_at' => ['sometimes', 'date', 'before_or_equal:now'],
        ];
    }
}
