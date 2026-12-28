<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Course;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CertificateTemplateService
{
    /** @param array<string, mixed> $data */
    public function create(Course $course, array $data, UploadedFile $file): CertificateTemplate
    {
        if (strtolower($file->getClientOriginalExtension()) === 'pdf') {
            $detected = [];
            try {
                $detected = app(PdfPlaceholderLocator::class)->locate($file->getPathname());
            } catch (ValidationException) {
                // PDF artwork may be clean; placeholder fields can be configured manually by coordinates.
            }
            $provided = collect($data['placeholders'] ?? [])->keyBy('key');
            $data['placeholders'] = $detected === [] ? array_values($data['placeholders'] ?? []) : array_map(static fn (array $placeholder): array => [
                ...(array) $provided->get($placeholder['key']), ...$placeholder,
                'label' => ((array) $provided->get($placeholder['key']))['label'] ?? Str::headline($placeholder['key']),
                'value_source' => ((array) $provided->get($placeholder['key']))['value_source'] ?? null,
                'required' => ((array) $provided->get($placeholder['key']))['required'] ?? true,
            ], $detected);
        }
        $path = null;
        try {
            return DB::transaction(function () use ($course, $data, $file, &$path): CertificateTemplate {
                $course = Course::query()->lockForUpdate()->findOrFail($course->id);
                $path = $this->store($file, 'certificates/templates/'.$course->id.'/'.Str::uuid(), 1);
                $default = (bool) ($data['is_default'] ?? false);
                if ($default) {
                    $course->certificateTemplates()->where('is_default', true)->update(['is_default' => false]);
                }

                return $course->certificateTemplates()->create([
                    ...$this->metadata($data), 'institute_id' => $course->institute_id,
                    'template_file_path' => $path, 'version_number' => 1,
                    'is_active' => true, 'is_default' => $default,
                ]);
            });
        } catch (Throwable $exception) {
            $this->cleanup($path);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(CertificateTemplate $template, array $data): void
    {
        DB::transaction(function () use ($template, $data): void {
            $template = $this->lock($template);
            $metadata = $this->metadata($data);
            if (strtolower(pathinfo($template->template_file_path, PATHINFO_EXTENSION)) === 'pdf') {
                $detected = collect($template->placeholders ?? [])->keyBy('key');
                foreach ($metadata['placeholders'] as &$placeholder) {
                    $position = $detected->get($placeholder['key']);
                    if (is_array($position)) {
                        $placeholder = [...array_intersect_key($position, array_flip(['page', 'x_pt', 'y_pt', 'width_pt', 'font_size', 'font_name', 'locations'])), ...$placeholder];
                    }
                }
                unset($placeholder);
            }
            $this->protectLastAcademic($template, $metadata['category'], $template->is_active);
            $default = (bool) ($data['is_default'] ?? $template->is_default);
            if ($metadata['category'] !== 'academic') {
                $default = false;
            }
            if ($default && ! $template->is_active) {
                throw ValidationException::withMessages(['is_default' => 'Activate this template before setting it as default.']);
            }
            if ($default) {
                $this->clearDefault($template);
            }
            $template->update([...$metadata, 'is_default' => $default]);
        });
    }

    public function replace(CertificateTemplate $template, UploadedFile $file): void
    {
        $placeholders = $template->placeholders ?? [];
        if (strtolower($file->getClientOriginalExtension()) === 'pdf') {
            $detected = [];
            try {
                $detected = app(PdfPlaceholderLocator::class)->locate($file->getPathname());
            } catch (ValidationException) {
                // Preserve saved manual coordinate fields when the replacement PDF has no literal tokens.
            }
            $previous = collect($placeholders)->keyBy('key');
            $placeholders = $detected === [] ? $placeholders : array_map(static fn (array $placeholder): array => [
                ...(array) $previous->get($placeholder['key']), ...$placeholder,
                'label' => ((array) $previous->get($placeholder['key']))['label'] ?? Str::headline($placeholder['key']),
                'value_source' => ((array) $previous->get($placeholder['key']))['value_source'] ?? null,
                'required' => ((array) $previous->get($placeholder['key']))['required'] ?? true,
            ], $detected);
        }
        $path = null;
        try {
            DB::transaction(function () use ($template, $file, $placeholders, &$path): void {
                $template = $this->lock($template);
                $version = $template->version_number + 1;
                // Keep every earlier path untouched; the template's database identity is stable.
                $path = $this->store($file, 'certificates/templates/'.$template->course_id.'/history/'.$template->id, $version);
                $template->update(['template_file_path' => $path, 'version_number' => $version, 'placeholders' => $placeholders]);
            });
        } catch (Throwable $exception) {
            $this->cleanup($path);
            throw $exception;
        }
    }

    public function setDefault(CertificateTemplate $template): void
    {
        DB::transaction(function () use ($template): void {
            $template = $this->lock($template);
            if ($template->category !== 'academic' || ! $template->is_active) {
                throw ValidationException::withMessages(['is_default' => 'Only an active Academic or Main template can be the default.']);
            }
            $this->clearDefault($template);
            $template->update(['is_default' => true]);
        });
    }

    public function status(CertificateTemplate $template, bool $active): void
    {
        DB::transaction(function () use ($template, $active): void {
            $template = $this->lock($template);
            $this->protectLastAcademic($template, $template->category, $active);
            $template->update(['is_active' => $active, 'is_default' => $active && $template->is_default]);
        });
    }

    public function delete(CertificateTemplate $template): void
    {
        DB::transaction(function () use ($template): void {
            $template = $this->lock($template);
            $this->protectLastAcademic($template, $template->category, false);
            if ($template->certificates()->exists()) {
                throw ValidationException::withMessages(['template' => 'Issued certificates reference this template. Deactivate it instead.']);
            }
            // Retain private files as version history; deletion removes the usable template record only.
            $template->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function metadata(array $data): array
    {
        $type = CertificateTemplateType::from($data['document_type']);

        return [...array_intersect_key($data, array_flip(['name', 'document_type', 'placeholders'])), 'category' => $type->category()];
    }

    private function lock(CertificateTemplate $template): CertificateTemplate
    {
        // Course-first locking serializes template changes with course activation and other template writes.
        Course::query()->lockForUpdate()->findOrFail($template->course_id);

        return CertificateTemplate::query()->lockForUpdate()->findOrFail($template->id);
    }

    private function clearDefault(CertificateTemplate $template): void
    {
        CertificateTemplate::query()->where('course_id', $template->course_id)->where('is_default', true)
            ->whereKeyNot($template->id)->update(['is_default' => false]);
    }

    private function protectLastAcademic(CertificateTemplate $template, string $category, bool $active): void
    {
        if ($template->category === 'academic' && $template->is_active && ($category !== 'academic' || ! $active)
            && ! CertificateTemplate::query()->where('course_id', $template->course_id)->where('category', 'academic')
                ->where('is_active', true)->whereKeyNot($template->id)->exists()) {
            throw ValidationException::withMessages(['template' => 'Keep at least one active Academic or Main template for this course.']);
        }
    }

    private function store(UploadedFile $file, string $directory, int $version): string
    {
        $extension = strtolower($file->getClientOriginalExtension()) === 'pdf' ? 'pdf' : 'docx';
        $name = 'v'.$version.'-'.Str::uuid().'.'.$extension;
        try {
            $path = $file->storeAs($directory, $name, 'local');
            if ($path === false) {
                throw new RuntimeException('Certificate template storage failed.');
            }

            return $path;
        } catch (Throwable $exception) {
            // A failed storage write can leave partial bytes even though no path was returned.
            $this->cleanup($directory.'/'.$name);
            throw $exception;
        }
    }

    private function cleanup(?string $path): void
    {
        if ($path !== null) {
            try {
                Storage::disk('local')->delete($path);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
