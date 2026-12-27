<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use Illuminate\Validation\Rule;

class CertificateRegistryRequest extends CertificateRosterRequest
{
    public function rules(): array
    {
        return [...parent::rules(),
            'document_type' => ['nullable', Rule::enum(CertificateTemplateType::class)],
            'tab' => ['nullable', Rule::in(['passed', 'ready', 'delivered'])],
            'passed_page' => ['sometimes', 'integer', 'min:1'],
            'ready_page' => ['sometimes', 'integer', 'min:1'],
            'delivered_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
