<?php

namespace App\Modules\Academy\Requests\CertificateControl;

use Illuminate\Foundation\Http\FormRequest;

class RecordCertificateReissueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reissued_at' => ['required', 'date', 'before_or_equal:now']];
    }
}
