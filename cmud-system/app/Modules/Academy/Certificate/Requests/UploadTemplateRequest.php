<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Modules\Academy\Certificate\Services\TemplateDocxFile;

class UploadTemplateRequest extends TemplateMetadataRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(),
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'file' => ['bail', 'required', 'file', 'extensions:docx', 'mimes:docx', 'max:10240', new TemplateDocxFile],
        ];
    }
}
