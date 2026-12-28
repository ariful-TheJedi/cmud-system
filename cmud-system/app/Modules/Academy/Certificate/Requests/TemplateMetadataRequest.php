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
        // Keep a single JSON wire contract for both multipart uploads and Inertia edits.
        if (is_array($this->input('placeholders'))) {
            $this->merge(['placeholders' => json_encode($this->input('placeholders'), JSON_THROW_ON_ERROR)]);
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
            'placeholders' => ['required', 'string', 'json', function (string $attribute, mixed $value, \Closure $fail): void {
                try {
                    $items = json_decode((string) $value, true, 32, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $fail('Placeholder configuration must be valid JSON.');

                    return;
                }
                if (! is_array($items) || ! array_is_list($items) || count($items) > 100) {
                    $fail('Placeholder configuration must be a JSON list with no more than 100 fields.');

                    return;
                }
                foreach ($items as $index => $item) {
                    if (! is_array($item) || ! isset($item['key'], $item['label'], $item['required'])) {
                        $fail("Placeholder item {$index} must be a JSON object with key, label, and required fields.");

                        return;
                    }
                    if (! is_string($item['key']) || preg_match('/^[a-z][a-z0-9_]*$/', $item['key']) !== 1 || ! is_string($item['label']) || ! is_bool($item['required'])) {
                        $fail("Placeholder item {$index} has invalid key, label, or required values.");

                        return;
                    }
                }
                $keys = array_column($items, 'key');
                if (count($keys) !== count(array_unique($keys))) {
                    $fail('Placeholder keys must be unique.');
                }
            }],
            'is_default' => ['sometimes', 'boolean', Rule::prohibitedIf($this->requestedType()?->supportsDefault() === false && $this->boolean('is_default'))],
        ];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        try {
            $data['placeholders'] = json_decode($data['placeholders'], true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $data['placeholders'] = [];
        }

        return $key === null ? $data : data_get($data, $key, $default);
    }

    private function requestedType(): ?CertificateTemplateType
    {
        $value = $this->input('document_type');

        return is_string($value) ? CertificateTemplateType::tryFrom($value) : null;
    }
}
