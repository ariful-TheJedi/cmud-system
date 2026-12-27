<?php

namespace App\Modules\Academy\Certificate\Requests;

use App\Models\Academy\Certificate\CertificateTemplate;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use App\Modules\Academy\Certificate\Policies\CertificateTemplatePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use JsonException;

class TemplateMetadataRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Multipart clients send placeholder metadata as JSON, while Inertia may send arrays.
        if (is_string($this->input('placeholders'))) {
            try {
                $this->merge(['placeholders' => json_decode($this->input('placeholders'), true, 32, JSON_THROW_ON_ERROR)]);
            } catch (JsonException) {
                // Leave malformed input intact so the array validation reports the field error.
            }
        }
    }

    public function authorize(): bool
    {
        $policy = app(CertificateTemplatePolicy::class);
        $policy->authorize($this->user(), $this instanceof UploadTemplateRequest ? 'upload' : 'update');
        $template = $this->route('template');
        if ($this->has('is_default') && $this->boolean('is_default') !== ($template instanceof CertificateTemplate && $template->is_default)) {
            $policy->authorize($this->user(), 'manage_default');
        }
        if ($template instanceof CertificateTemplate && $template->is_default && $this->requestedType()?->supportsDefault() === false) {
            $policy->authorize($this->user(), 'manage_default');
        }

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'document_type' => ['required', Rule::enum(CertificateTemplateType::class)],
            'placeholders' => ['present', 'array', 'list', 'max:100'],
            'placeholders.*' => ['required', 'array:key,label,value_source,required'],
            'placeholders.*.key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct:strict'],
            'placeholders.*.label' => ['required', 'string', 'max:150'],
            'placeholders.*.value_source' => ['nullable', 'string', 'max:150'],
            'placeholders.*.required' => ['required', 'boolean'],
            'is_default' => ['sometimes', 'boolean', Rule::prohibitedIf($this->requestedType()?->supportsDefault() === false && $this->boolean('is_default'))],
        ];
    }

    private function requestedType(): ?CertificateTemplateType
    {
        $value = $this->input('document_type');

        return is_string($value) ? CertificateTemplateType::tryFrom($value) : null;
    }
}
