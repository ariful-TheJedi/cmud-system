<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Policies\CertificateTemplatePolicy;
use App\Modules\Academy\Certificate\Services\TemplateDocxFile;
use App\Modules\Academy\Certificate\Services\TemplatePdfFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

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
        return ['file' => ['bail', 'required', 'file', 'extensions:docx,pdf', 'mimes:docx,pdf', 'max:10240', function (string $attribute, mixed $value, \Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }
            $rule = strtolower($value->getClientOriginalExtension()) === 'pdf' ? new TemplatePdfFile : new TemplateDocxFile;
            $rule->validate($attribute, $value, $fail);
        }]];
    }
}
