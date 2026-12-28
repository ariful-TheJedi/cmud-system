<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Services\TemplateDocxFile;
use App\Modules\Academy\Certificate\Services\TemplatePdfFile;
use Illuminate\Http\UploadedFile;

class UploadTemplateRequest extends TemplateMetadataRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(),
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'file' => ['bail', 'required', 'file', 'extensions:docx,pdf', 'mimes:docx,pdf', 'max:10240', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $value instanceof UploadedFile) {
                    return;
                }
                $rule = strtolower($value->getClientOriginalExtension()) === 'pdf' ? new TemplatePdfFile : new TemplateDocxFile;
                $rule->validate($attribute, $value, $fail);
            }],
        ];
    }
}
