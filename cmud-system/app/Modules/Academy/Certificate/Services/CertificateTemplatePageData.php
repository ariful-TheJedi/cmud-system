<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Course;
use App\Models\Security\User;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use App\Modules\Academy\Certificate\Policies\CertificateTemplatePolicy;
use App\Modules\Institute\Services\Institute\InstituteProfile;

/** Explicit browser contract: no model serialization or private filesystem paths. */
class CertificateTemplatePageData
{
    /**
     * @param  array{course_id?: int|null, search?: string|null, section?: string|null, page?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function forPage(User $user, array $filters): array
    {
        $query = Course::query()->where('institute_id', app(InstituteProfile::class)->id() ?? 0);
        $selected = isset($filters['course_id']) ? (clone $query)->findOrFail($filters['course_id']) : null;
        $courses = $query->when($filters['search'] ?? null, fn ($query, $search) => $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($search).'%']))
            ->withExists(['certificateTemplates as has_active_academic_template' => fn ($query) => $query->where('category', 'academic')->where('is_active', true)])
            ->orderBy('name')->paginate(15)->withQueryString()->through(fn (Course $course): array => [
                'id' => $course->id, 'name' => $course->name, 'status' => $course->getRawOriginal('status'),
                'has_active_academic_template' => (bool) $course->getAttribute('has_active_academic_template'),
            ]);
        $templates = $selected?->certificateTemplates()->orderByDesc('is_default')->orderBy('name')->get() ?? collect();

        return [
            'courses' => $courses,
            'selectedCourse' => $selected ? ['id' => $selected->id, 'name' => $selected->name] : null,
            'templates' => $templates->map(fn ($template) => $this->template($template))->values()->all(),
            'academicTemplates' => $templates->where('category', 'academic')->map(fn ($template) => $this->template($template))->values()->all(),
            'extendedTemplates' => $templates->where('category', 'extended')->map(fn ($template) => $this->template($template))->values()->all(),
            'permissions' => app(CertificateTemplatePolicy::class)->permissions($user),
            'filters' => ['search' => $filters['search'] ?? '', 'section' => $filters['section'] ?? 'academic'],
            'actions' => ['index' => route('academy.certificates.templates.index'), 'store' => route('academy.certificates.templates.store')],
            'documentTypes' => CertificateTemplateType::options(),
            'defaultEligibleTypes' => array_values(array_map(fn (CertificateTemplateType $type): string => $type->value, array_filter(CertificateTemplateType::cases(), fn (CertificateTemplateType $type): bool => $type->supportsDefault()))),
            'flash' => ['success' => session('success'), 'error' => session('error')],
        ];
    }

    /** @return array<string, mixed> */
    private function template(CertificateTemplate $template): array
    {
        $data = [
            'id' => $template->id, 'name' => $template->name, 'category' => $template->category, 'document_type' => $template->document_type->value,
            'version_number' => $template->version_number, 'is_default' => $template->is_default,
            'is_active' => $template->is_active, 'placeholders' => $template->placeholders ?? [],
            'created_at' => $template->created_at?->toIso8601String(),
        ];
        foreach (['view', 'preview', 'download', 'update', 'replace', 'default', 'status', 'destroy'] as $action) {
            $data[$action.'_url'] = route('academy.certificates.templates.'.$action, $template);
        }

        return $data;
    }
}
