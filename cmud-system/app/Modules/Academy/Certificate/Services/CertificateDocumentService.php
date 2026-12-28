<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Security\AuditLog;
use App\Models\Security\User;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use App\Modules\Academy\Certificate\Policies\CertificatePrintingPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\Settings;
use RuntimeException;
use Throwable;

/** Private immutable document artifacts; all lifecycle state continues to live on existing certificate records. */
class CertificateDocumentService
{
    public function __construct(
        private CertificateAccessService $access,
        private CertificateDocumentIdentityService $identities,
        private CertificatePrintEligibilityService $eligibility,
        private CertificatePrintingPolicy $permissions,
        private CertificatePlaceholderService $placeholders,
        private CertificatePdfConverter $converter,
        private CertificateTemplatePreviewService $preview,
        private CertificateRecordService $records,
    ) {}

    /** Resolve editable text for the selected enrollment, document type, template, and reissue cycle. */
    public function placeholderOptions(int $enrollmentId, array $input, User $user): array
    {
        $enrollment = $this->access->enrollment($enrollmentId, $user);
        $enrollment->loadMissing(['course', 'student']);
        $stage = isset($input['stage_record_id']) ? $this->access->stage($enrollment, $input['stage_record_id']) : null;
        $template = $this->identities->template($enrollment, $input['template_id'], $input['document_type']);
        $certificate = $this->identities->find($enrollment, $stage, $input['document_type']);
        $reissue = $this->reissue($certificate, $input['reissue_request_id'] ?? null, $user);
        $isPdf = strtolower(pathinfo($template->template_file_path, PATHINFO_EXTENSION)) === 'pdf';
        $tokens = $isPdf ? array_column($template->placeholders ?? [], 'key') : (new WordCertificateTemplate(Storage::disk('local')->path($template->template_file_path)))->getVariables();
        $defaults = $this->placeholders->values($enrollment, $stage, $certificate, $reissue, $template, $tokens, $input, 'placeholders');
        $saved = array_map(static fn ($value): string => (string) ($value ?? ''), $this->savedOverrides($certificate, $reissue, $template));
        $definitions = collect($template->placeholders ?? [])->keyBy('key');

        return ['overrides' => $saved, 'fields' => collect($defaults)->map(fn (string $value, string $key): array => [
            'key' => $key, 'label' => $definitions->get($key)['label'] ?? Str::headline($key),
            'default_value' => $value, 'value' => array_key_exists($key, $saved) ? (string) ($saved[$key] ?? '') : $value,
        ])->values()->all()];
    }

    /** @return array<string, mixed> */
    public function options(int $enrollmentId, ?int $stageId, User $user): array
    {
        $enrollment = $this->access->enrollment($enrollmentId, $user);
        $enrollment->loadMissing(['course', 'student']);
        $stage = $stageId === null ? null : $this->access->stage($enrollment, $stageId);
        $legacy = $this->identities->scope($enrollment, $stage)->whereNull('document_type')->get();
        $templates = $enrollment->course->certificateTemplates()->where('is_active', true)
            ->where('institute_id', $enrollment->course->institute_id)->orderByDesc('is_default')->orderBy('name')->get();
        $documents = [];
        foreach (CertificateTemplateType::cases() as $type) {
            $certificate = $this->identities->find($enrollment, $stage, $type->value);
            $reissue = $certificate?->reissueRequests()->latest('id')->first();
            $printReissue = $reissue?->getRawOriginal('status') === 'issued' ? $reissue : null;
            $reason = $legacy->isNotEmpty() ? 'Assign the legacy certificate document types below before generating documents.' : $this->eligibility->reason($enrollment, $stage, $certificate, $printReissue);
            $choices = $templates->filter(fn (CertificateTemplate $template) => $template->document_type === $type)->values();
            $available = $choices->filter(fn (CertificateTemplate $template) => Storage::disk('local')->exists($template->template_file_path));
            $templateReason = $choices->isEmpty()
                ? 'No '.$type->label().' template uploaded for this course. Preview and printing are unavailable.'
                : ($available->isEmpty() ? 'The uploaded '.$type->label().' template file is missing. Upload or replace this type’s template before previewing.' : null);
            $reason = $templateReason ?? $reason;
            $canPrint = $this->permissions->allows($user, 'academy.certificates.print') && ($printReissue === null || $this->permissions->allows($user, 'academy.certificate_reissues.issue'));
            $printReason = $this->eligibility->printReason($enrollment, $stage, $certificate, $printReissue);
            $documents[] = [
                'document_type' => $type->value, 'label' => $type->label(),
                'has_template' => $available->isNotEmpty(), 'template_message' => $templateReason,
                'certificate' => $certificate ? $this->records->certificate($certificate) : null,
                'lifecycle_status' => $certificate ? $this->records->certificate($certificate)['workflow_status'] : ($this->eligibility->reason($enrollment, $stage, null, null) === null ? 'eligible' : 'not_eligible'),
                'reissue_request' => $reissue ? $this->records->application($reissue) : null,
                'reissue_request_id' => $printReissue?->id,
                'templates' => $choices->map(fn (CertificateTemplate $template): array => [
                    'id' => $template->id, 'name' => $template->name, 'version_number' => $template->version_number,
                    'is_default' => $template->is_default, 'file_available' => Storage::disk('local')->exists($template->template_file_path),
                ])->all(),
                'selected_template_id' => $available->firstWhere('is_default', true)?->id ?? ($available->count() === 1 ? $available->first()?->id : null),
                'can_generate' => $reason === null && $canPrint, 'can_print' => $reason === null && $printReason === null && $canPrint, 'blocked_reason' => $reason,
                'print_blocked_reason' => $templateReason ?? $printReason,
                'can_deliver' => $certificate?->getRawOriginal('status') === 'issued' && $certificate->printed_at !== null && $this->permissions->allows($user, 'academy.certificates.deliver'),
                'can_issue' => $available->isNotEmpty() && $legacy->isEmpty() && $this->permissions->allows($user, 'academy.certificates.issue') && ! in_array($certificate?->getRawOriginal('status'), ['issued', 'delivered'], true) && $this->eligibility->reason($enrollment, $stage, null, null) === null,
                'can_reissue' => $certificate?->getRawOriginal('status') === 'delivered' && $this->permissions->allows($user, 'academy.certificate_reissues.request') && ! $certificate->reissueRequests()->whereIn('status', ['requested', 'under_review', 'approved', 'processing', 'issued'])->exists(),
            ];
        }

        return [
            'student' => $enrollment->student->only(['id', 'student_code', 'full_name']),
            'enrollment' => ['id' => $enrollment->id, 'enrollment_code' => $enrollment->enrollment_code, 'course' => $enrollment->course->only(['id', 'name'])],
            'stage_record_id' => $stage?->id, 'documents' => $documents,
            'legacy_certificates' => $legacy->map(fn (Certificate $certificate): array => [
                'id' => $certificate->id, 'certificate_number' => $certificate->certificate_number,
                'status' => $certificate->getRawOriginal('status'), 'template_name' => $certificate->certificateTemplate?->name,
                'suggested_type' => $certificate->certificateTemplate?->getRawOriginal('document_type'),
                'assign_url' => route('certificate-control.documents.assign-type', $certificate),
            ])->all(),
            'document_types' => CertificateTemplateType::options(),
            'permissions' => [
                'can_print' => $this->permissions->allows($user, 'academy.certificates.print'),
                'can_assign_types' => $this->permissions->allows($user, 'academy.certificates.issue'),
                'can_deliver' => $this->permissions->allows($user, 'academy.certificates.deliver'),
                'can_review' => $this->permissions->allows($user, 'academy.certificate_reissues.review'),
                'can_decide' => $this->permissions->allows($user, 'academy.certificate_reissues.decide'),
                'can_reissue' => $this->permissions->allows($user, 'academy.certificate_reissues.issue'),
                'can_deliver_reissue' => $this->permissions->allows($user, 'academy.certificate_reissues.deliver'),
            ],
            'generate_url' => route('certificate-control.documents.generate', ['enrollment' => $enrollment->id]),
        ];
    }

    /** @param array{stage_record_id?: int|null, documents: list<array<string, mixed>>} $data
     * @return list<array<string, mixed>>
     */
    public function generate(int $enrollmentId, array $data, User $user): array
    {
        $this->permissions->authorize($user);
        $prepared = [];
        $disk = Storage::disk('local');
        try {
            // Snapshot inputs under the same ownership locks used by delivery, then release before LibreOffice.
            DB::transaction(function () use ($enrollmentId, $data, $user, $disk, &$prepared): void {
                $enrollment = $this->access->enrollment($enrollmentId, $user, true);
                $enrollment->loadMissing(['course', 'student']);
                $stage = isset($data['stage_record_id']) ? $this->access->stage($enrollment, $data['stage_record_id'], true) : null;
                if ($this->identities->scope($enrollment, $stage)->whereNull('document_type')->exists()) {
                    throw ValidationException::withMessages(['documents' => 'Assign document types to legacy certificates first.']);
                }
                foreach ($data['documents'] as $index => $input) {
                    $field = 'documents.'.$index;
                    $certificate = $this->identities->find($enrollment, $stage, $input['document_type'], true);
                    $reissue = $this->reissue($certificate, $input['reissue_request_id'] ?? null, $user);
                    $this->eligibility->assertAllowed($enrollment, $stage, $certificate, $reissue, $field);
                    $template = $this->identities->template($enrollment, $input['template_id'], $input['document_type']);
                    if (! array_key_exists('placeholder_values', $input)) {
                        $input['placeholder_values'] = $this->savedOverrides($certificate, $reissue, $template);
                    }
                    $id = (string) Str::uuid();
                    $directory = 'certificates/generated/'.$id;
                    $prepared[] = ['id' => $id, 'directory' => $directory, 'input' => $input, 'template' => $template, 'certificate_id' => $certificate?->id, 'identity' => $this->fingerprint($certificate), 'reissue_request_id' => $reissue?->id, 'enrollment_id' => $enrollment->id, 'stage_record_id' => $stage?->id];
                    $isPdf = strtolower(pathinfo($template->template_file_path, PATHINFO_EXTENSION)) === 'pdf';
                    $extension = $isPdf ? 'pdf' : 'docx';
                    $pdfDefinitions = [];
                    if ($isPdf) {
                        try {
                            $pdfDefinitions = app(PdfPlaceholderLocator::class)->locate($disk->path($template->template_file_path));
                        } catch (ValidationException) {
                            // Clean PDF artwork uses manually configured coordinates from template metadata.
                        }
                        $configured = collect($template->placeholders ?? [])->keyBy('key');
                        foreach ($pdfDefinitions as &$definition) {
                            $definition = [...(array) $configured->get($definition['key']), ...$definition];
                        }
                        unset($definition);
                        if ($pdfDefinitions === []) {
                            $pdfDefinitions = $template->placeholders ?? [];
                        }
                    }
                    if (! $disk->makeDirectory($directory) || (! $isPdf && ! $disk->copy($template->template_file_path, $directory.'/document.'.$extension))) {
                        throw new RuntimeException('Unable to copy the private certificate template.');
                    }
                    $tokens = $isPdf ? array_column($template->placeholders ?? [], 'key') : (new WordCertificateTemplate($disk->path($directory.'/document.docx')))->getVariables();
                    $values = $this->placeholders->values($enrollment, $stage, $certificate, $reissue, $template, $tokens, $input, $field);
                    $prepared[array_key_last($prepared)]['values'] = $values;
                    $prepared[array_key_last($prepared)]['is_pdf'] = $isPdf;
                    $prepared[array_key_last($prepared)]['pdf_definitions'] = $pdfDefinitions;
                }
            });
            foreach ($prepared as $item) {
                $path = $disk->path($item['directory'].'/document.'.($item['is_pdf'] ? 'pdf' : 'docx'));
                if ($item['is_pdf']) {
                    app(CertificatePdfTemplateRenderer::class)->render(
                        $disk->path($item['template']->template_file_path),
                        $path,
                        $item['values'],
                        $item['pdf_definitions'],
                    );
                    clearstatcache(true, $path);
                    if (! is_file($path) || filesize($path) === 0) {
                        throw new RuntimeException('Unable to finalize the generated certificate PDF.');
                    }

                    continue;
                }
                $escaping = Settings::isOutputEscapingEnabled();
                Settings::setOutputEscapingEnabled(true);
                try {
                    $processor = new WordCertificateTemplate($path);
                    $processor->setValues($item['values']);
                    $processor->saveAs($path);
                } finally {
                    Settings::setOutputEscapingEnabled($escaping);
                }
                $this->preview->trimTrailingEmptyParagraphs($path);
                $this->converter->convert($path);
            }

            return DB::transaction(function () use ($enrollmentId, $data, $user, $disk, $prepared): array {
                $enrollment = $this->access->enrollment($enrollmentId, $user, true);
                $enrollment->loadMissing(['course', 'student']);
                $stage = isset($data['stage_record_id']) ? $this->access->stage($enrollment, $data['stage_record_id'], true) : null;
                $result = [];
                foreach ($prepared as $item) {
                    $type = $item['input']['document_type'];
                    $certificate = $this->identities->find($enrollment, $stage, $type, true);
                    if (($certificate?->id !== $item['certificate_id'] && $item['certificate_id'] !== null) || $this->fingerprint($certificate) !== $item['identity']) {
                        throw ValidationException::withMessages(['documents' => 'The certificate changed while generating. Refresh and generate it again.']);
                    }
                    $reissue = $this->reissue($certificate, $item['reissue_request_id'], $user);
                    $this->eligibility->assertAllowed($enrollment, $stage, $certificate, $reissue);
                    $this->identities->template($enrollment, $item['template']->id, $type);
                    if ($certificate === null) {
                        $certificate = Certificate::query()->create([
                            'enrollment_id' => $stage === null ? $enrollment->id : null, 'student_stage_record_id' => $stage?->id,
                            'document_type' => $type, 'certificate_template_id' => $item['template']->id,
                            'recipient_name' => $enrollment->student->full_name, 'course_title' => $enrollment->course->name, 'status' => 'pending',
                        ]);
                    }
                    $target = $reissue ?? $certificate;
                    if ($target->printed_at !== null) {
                        $previous = $this->latestManifest($certificate, $reissue);
                        if (($previous['placeholder_values'] ?? null) !== $item['values']
                            || ($previous['template_id'] ?? null) !== $item['template']->id
                            || ($previous['template_version'] ?? null) !== $item['template']->version_number) {
                            // A changed document needs its own print step before it can be delivered.
                            $target->update(['printed_at' => null]);
                        }
                    }
                    $manifest = [
                        'id' => $item['id'], 'certificate_id' => $certificate->id, 'document_type' => $type,
                        'enrollment_id' => $enrollment->id, 'stage_record_id' => $stage?->id,
                        'reissue_request_id' => $reissue?->id, 'created_by' => $user->id, 'created_at' => now()->toIso8601String(),
                        'template_id' => $item['template']->id, 'template_name' => $item['template']->name, 'template_version' => $item['template']->version_number,
                        'identity' => $this->fingerprint($certificate),
                        'placeholder_values' => $item['values'],
                        'placeholder_overrides' => $item['input']['placeholder_values'],
                    ];
                    if (! $disk->put($item['directory'].'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR))) {
                        throw new RuntimeException('Unable to store generated document details.');
                    }
                    // Replacement artifacts must not overwrite the original certificate's stored document.
                    if ($reissue === null) {
                        $certificate->update(['certificate_file_path' => $item['directory'].'/document.pdf']);
                    }
                    $this->audit($user, $certificate, 'certificate.document_generated', ['generation_id' => $item['id'], 'document_type' => $type, 'reissue_request_id' => $reissue?->id, 'overridden_placeholders' => array_keys($item['input']['placeholder_values'])]);
                    $result[] = $this->transform($manifest);
                }

                return $result;
            });
        } catch (Throwable $exception) {
            foreach ($prepared as $item) {
                try {
                    File::deleteDirectory($disk->path($item['directory']));
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }
            throw $exception;
        }
    }

    /** @return array<string, mixed> */
    public function artifact(string $id, User $user, bool $print = false): array
    {
        abort_unless(Str::isUuid($id), 404);
        $disk = Storage::disk('local');
        $file = 'certificates/generated/'.$id.'/manifest.json';
        abort_unless($disk->exists($file), 404);
        $manifest = json_decode($disk->get($file), true, 32, JSON_THROW_ON_ERROR);
        $this->permissions->authorize($user, $manifest['reissue_request_id'] !== null);

        return DB::transaction(function () use ($manifest, $user, $id, $print): array {
            $certificate = $this->access->lockCertificate($manifest['certificate_id'], $user);
            $enrollment = $this->access->owner($certificate, $user);
            abort_unless((int) $enrollment->id === (int) $manifest['enrollment_id'] && $certificate->document_type === $manifest['document_type'], 404);
            // Old preview URLs cannot be used under another type after template metadata changes.
            $this->identities->template($enrollment, (int) $manifest['template_id'], $manifest['document_type']);
            $stage = $manifest['stage_record_id'] === null ? null : $this->access->stage($enrollment, $manifest['stage_record_id'], true);
            $reissue = $this->reissue($certificate, $manifest['reissue_request_id'], $user);
            $this->eligibility->assertAllowed($enrollment, $stage, $certificate, $reissue);
            if ($this->fingerprint($certificate) !== $manifest['identity']) {
                throw ValidationException::withMessages(['document' => 'The recorded number or date changed. Generate a fresh document before printing.']);
            }
            if ($print) {
                if (($this->latestManifest($certificate, $reissue)['id'] ?? null) !== $manifest['id']) {
                    throw ValidationException::withMessages(['document' => 'A newer preview exists for this certificate. Print the latest preview.']);
                }
                $reason = $this->eligibility->printReason($enrollment, $stage, $certificate, $reissue);
                if ($reason !== null) {
                    throw ValidationException::withMessages(['document' => $reason]);
                }
                // Record the accepted print request, never a preview or download, for this type and cycle only.
                $target = $reissue ?? $certificate;
                if ($target->printed_at === null) {
                    $target->update(['printed_at' => now()->utc()]);
                }
                $this->audit($user, $certificate, 'certificate.print_requested', ['generation_id' => $id, 'reissue_request_id' => $reissue?->id]);
            }

            return $manifest;
        });
    }

    /** @param array<string, mixed> $manifest
     * @return array<string, mixed>
     */
    public function transform(array $manifest): array
    {
        $certificate = Certificate::query()->findOrFail($manifest['certificate_id']);

        return [
            'enrollment_id' => $manifest['enrollment_id'],
            'can_print' => $manifest['reissue_request_id'] !== null || $certificate->getRawOriginal('status') === 'issued',
            'generation_id' => $manifest['id'], 'certificate_id' => $manifest['certificate_id'], 'document_type' => $manifest['document_type'],
            'label' => CertificateTemplateType::from($manifest['document_type'])->label(),
            'template' => ['id' => $manifest['template_id'], 'name' => $manifest['template_name'], 'version_number' => $manifest['template_version']],
            'reissue_request_id' => $manifest['reissue_request_id'],
            'preview_url' => route('certificate-control.documents.preview', ['generation' => $manifest['id']]),
            'pdf_url' => route('certificate-control.documents.download', ['generation' => $manifest['id'], 'format' => 'pdf']),
            'docx_url' => Storage::disk('local')->exists('certificates/generated/'.$manifest['id'].'/document.docx') ? route('certificate-control.documents.download', ['generation' => $manifest['id'], 'format' => 'docx']) : null,
            'print_url' => route('certificate-control.documents.print', ['generation' => $manifest['id']]),
        ];
    }

    /** Existing current-cycle files can be reused; reads never generate or advance a lifecycle. */
    public function currentDocument(Certificate $certificate, ?CertificateReissueRequest $reissue): ?array
    {
        $manifest = $this->latestManifest($certificate, $reissue);
        if ($manifest === [] || ($manifest['identity'] ?? null) !== $this->fingerprint($certificate)
            || ! Storage::disk('local')->exists('certificates/generated/'.$manifest['id'].'/document.pdf')) {
            return null;
        }
        $delivered = $reissue !== null ? $reissue->delivery !== null : $certificate->getRawOriginal('status') === 'delivered' || $certificate->delivered_at !== null;

        return $delivered ? $this->historyDescriptor($manifest) : $this->transform($manifest);
    }

    /** Historical preview bypasses current-template/printing eligibility, but never ownership or delivery checks. */
    public function historicalArtifact(int $certificateId, string $generation, User $user): array
    {
        $certificate = $this->access->certificate($certificateId, $user);
        $owner = $this->access->owner($certificate, $user);
        abort_unless(Str::isUuid($generation), 404);
        $disk = Storage::disk('local');
        $path = 'certificates/generated/'.$generation.'/manifest.json';
        abort_unless($disk->exists($path), 404);
        $manifest = json_decode($disk->get($path), true, 32, JSON_THROW_ON_ERROR);
        abort_unless(($manifest['certificate_id'] ?? null) === $certificate->id && ($manifest['enrollment_id'] ?? null) === $owner->id
            && ($manifest['document_type'] ?? null) === $certificate->document_type, 404);
        if ($manifest['reissue_request_id'] !== null) {
            $cycle = $certificate->reissueRequests()->findOrFail($manifest['reissue_request_id']);
            abort_unless($cycle->delivery()->exists(), 404);
        } else {
            abort_unless($certificate->getRawOriginal('status') === 'delivered' || $certificate->delivered_at !== null
                || $certificate->deliveries()->whereNull('certificate_reissue_request_id')->exists(), 404);
        }
        abort_unless(($manifest['identity'] ?? null) === $this->fingerprint($certificate), 404);
        abort_unless($disk->exists('certificates/generated/'.$generation.'/document.pdf'), 404);

        return $manifest;
    }

    public function historyDescriptor(array $manifest): array
    {
        return [...$this->transform($manifest), 'can_print' => false, 'historical' => true, 'docx_url' => null, 'print_url' => null,
            'created_at' => $manifest['created_at'],
            'preview_url' => route('certificate-control.documents.history-preview', ['certificate' => $manifest['certificate_id'], 'generation' => $manifest['id']]),
            'pdf_url' => route('certificate-control.documents.history-file', ['certificate' => $manifest['certificate_id'], 'generation' => $manifest['id']])];
    }

    /** Completed cycles retain every generated version, without exposing another type's files. */
    public function historyDocuments(Certificate $certificate): array
    {
        $certificate->loadMissing(['deliveries', 'reissueRequests.delivery']);
        $events = AuditLog::query()->where('subject_type', $certificate->getMorphClass())->where('subject_id', $certificate->id)
            ->where('action', 'certificate.document_generated')->orderByDesc('id')->get();
        $disk = Storage::disk('local');
        $history = [];
        foreach ($events as $event) {
            $id = $event->new_values['generation_id'] ?? null;
            if (! is_string($id) || ! Str::isUuid($id) || ! $disk->exists('certificates/generated/'.$id.'/manifest.json')) {
                continue;
            }
            $manifest = json_decode($disk->get('certificates/generated/'.$id.'/manifest.json'), true);
            if (($manifest['certificate_id'] ?? null) !== $certificate->id || ($manifest['document_type'] ?? null) !== $certificate->document_type
                || ($manifest['identity'] ?? null) !== $this->fingerprint($certificate) || ! $disk->exists('certificates/generated/'.$id.'/document.pdf')) {
                continue;
            }
            $cycle = $manifest['reissue_request_id'] === null ? null : $certificate->reissueRequests->firstWhere('id', $manifest['reissue_request_id']);
            $delivered = $manifest['reissue_request_id'] === null
                ? ($certificate->getRawOriginal('status') === 'delivered' || $certificate->delivered_at !== null || $certificate->deliveries->whereNull('certificate_reissue_request_id')->isNotEmpty())
                : $cycle?->delivery !== null;
            if ($delivered) {
                $history[] = $this->historyDescriptor($manifest);
            }
        }

        return $history;
    }

    private function reissue(?Certificate $certificate, ?int $id, User $user): ?CertificateReissueRequest
    {
        if ($id === null) {
            return null;
        }
        $this->permissions->authorize($user, true);
        abort_unless($certificate !== null, 404);

        return $certificate->reissueRequests()->lockForUpdate()->findOrFail($id);
    }

    /** Restore edits only from this template's latest document in the same certificate/reissue cycle. */
    private function savedOverrides(?Certificate $certificate, ?CertificateReissueRequest $reissue, CertificateTemplate $template): array
    {
        $manifest = $this->latestManifest($certificate, $reissue);
        if (($manifest['template_id'] ?? null) !== $template->id || ($manifest['template_version'] ?? null) !== $template->version_number) {
            return [];
        }

        return $manifest['placeholder_overrides'] ?? [];
    }

    /** Read only a private generation that belongs to this exact certificate and cycle. */
    private function latestManifest(?Certificate $certificate, ?CertificateReissueRequest $reissue): array
    {
        if ($certificate === null) {
            return [];
        }
        $event = AuditLog::query()->where('subject_type', $certificate->getMorphClass())
            ->where('subject_id', $certificate->id)->where('action', 'certificate.document_generated')
            ->where('new_values->reissue_request_id', $reissue?->id)->orderByDesc('id')->first();
        $id = $event?->new_values['generation_id'] ?? null;
        if (! is_string($id) || ! Str::isUuid($id)) {
            return [];
        }
        $disk = Storage::disk('local');
        $path = 'certificates/generated/'.$id.'/manifest.json';
        if (! $disk->exists($path)) {
            return [];
        }
        $manifest = json_decode($disk->get($path), true);
        if (! is_array($manifest) || ($manifest['certificate_id'] ?? null) !== $certificate->id
            || ($manifest['document_type'] ?? null) !== $certificate->document_type
            || ($manifest['reissue_request_id'] ?? null) !== $reissue?->id) {
            return [];
        }

        return $manifest;
    }

    /** @return array{certificate_number: string|null, issued_on: string|null} */
    private function fingerprint(?Certificate $certificate): array
    {
        return ['certificate_number' => $certificate?->certificate_number, 'issued_on' => $certificate?->getRawOriginal('issued_on')];
    }

    /** @param array<string, mixed> $data */
    private function audit(User $user, Certificate $certificate, string $action, array $data): void
    {
        AuditLog::query()->create(['actor_user_id' => $user->id, 'action' => $action, 'description' => 'Staff '.str_replace('.', ' ', $action).'.',
            'subject_type' => $certificate->getMorphClass(), 'subject_id' => $certificate->id, 'new_values' => $data]);
    }
}
