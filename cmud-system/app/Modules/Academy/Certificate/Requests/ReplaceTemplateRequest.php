<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Policies\CertificateTemplatePolicy;
use App\Modules\Academy\Certificate\Services\TemplateDocxFile;
use Illuminate\Foundation\Http\FormRequest;

class ReplaceTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CertificateTemplatePolicy::class)->authorize($this->user(), 'replace');

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['file' => ['bail', 'required', 'file', 'extensions:docx', 'mimes:docx', 'max:10240', new TemplateDocxFile]];
    }
}
