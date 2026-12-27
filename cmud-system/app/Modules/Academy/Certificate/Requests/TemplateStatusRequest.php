<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Policies\CertificateTemplatePolicy;
use Illuminate\Foundation\Http\FormRequest;

class TemplateStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CertificateTemplatePolicy::class)->authorize($this->user(), 'change_status');

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
