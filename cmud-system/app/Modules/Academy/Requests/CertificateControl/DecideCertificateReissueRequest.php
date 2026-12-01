<?php

namespace App\Modules\Academy\Requests\CertificateControl;

use Illuminate\Foundation\Http\FormRequest;

class DecideCertificateReissueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:approved,rejected'],
            'decision_note' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }
}
