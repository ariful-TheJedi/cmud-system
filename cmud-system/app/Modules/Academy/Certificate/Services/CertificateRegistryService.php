<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Security\User;
use App\Modules\Academy\Certificate\Policies\CertificatePrintingPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

/** Query certificate records independently of the passed-student roster and its pagination. */
class CertificateRegistryService
{
    public function __construct(
        private CertificateAccessService $access,
        private CertificateRecordService $records,
        private CertificateDocumentService $documents,
        private CertificatePrintingPolicy $permissions,
    ) {}

    private function query(array $filters, User $user): Builder
    {
        $owner = function (Builder $enrollment) use ($filters, $user): void {
            $this->access->scopeEnrollments($enrollment, $user)
                ->when($filters['course_id'] ?? null, fn (Builder $q, $id) => $q->where('course_id', $id))
                ->when($filters['batch_id'] ?? null, fn (Builder $q, $id) => $q->where('batch_id', $id))
                ->when($filters['branch_id'] ?? null, fn (Builder $q, $id) => $q->where('branch_id', $id));
        };

        return Certificate::query()->where(fn (Builder $q) => $q->whereHas('enrollment', $owner)->orWhereHas('studentStageRecord.enrollment', $owner))
            ->when($filters['document_type'] ?? null, fn (Builder $q, $type) => $q->where('document_type', $type))
            ->when(filled($filters['search'] ?? null), function (Builder $q) use ($filters): void {
                $term = '%'.mb_strtolower(trim($filters['search'])).'%';
                $matchingOwner = fn (Builder $owner) => $owner->where(function (Builder $q) use ($term): void {
                    $q->whereRaw('LOWER(enrollment_code) LIKE ?', [$term])->orWhereHas('student', fn (Builder $student) => $student
                        ->whereRaw('LOWER(full_name) LIKE ?', [$term])->orWhereRaw('LOWER(student_code) LIKE ?', [$term])
                        ->orWhere('phone', 'like', $term)->orWhere('bmdc_number', 'like', $term));
                });
                $q->where(fn (Builder $q) => $q->whereRaw('LOWER(certificate_number) LIKE ?', [$term])
                    ->orWhereHas('enrollment', $matchingOwner)->orWhereHas('studentStageRecord.enrollment', $matchingOwner));
            });
    }

    private function ready(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->where(fn (Builder $original) => $original->where('status', 'issued')->whereNull('delivered_at')
                ->whereDoesntHave('deliveries', fn (Builder $delivery) => $delivery->whereNull('certificate_reissue_request_id')))
                ->orWhereHas('latestReissue', fn (Builder $reissue) => $reissue->where('status', 'issued')->whereNotNull('reissued_at')->whereDoesntHave('delivery'));
        });
    }

    private function delivered(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', 'delivered')->orWhereNotNull('delivered_at')
            ->orWhereHas('deliveries', fn (Builder $delivery) => $delivery->whereNull('certificate_reissue_request_id')))
            ->whereDoesntHave('latestReissue', fn (Builder $reissue) => $reissue->where('status', 'issued')->whereNotNull('reissued_at')->whereDoesntHave('delivery'));
    }

    public function counts(array $filters, User $user): array
    {
        return ['ready' => $this->ready($this->query($filters, $user))->count(), 'delivered' => $this->delivered($this->query($filters, $user))->count()];
    }

    public function listing(string $stage, array $filters, User $user): array
    {
        $query = $this->query($filters, $user);
        $query = $stage === 'ready' ? $this->ready($query) : $this->delivered($query);
        $page = $query->with([
            'enrollment.student', 'enrollment.course.certificateTemplates', 'enrollment.branch', 'enrollment.batch',
            'studentStageRecord.enrollment.student', 'studentStageRecord.enrollment.course.certificateTemplates',
            'studentStageRecord.enrollment.branch', 'studentStageRecord.enrollment.batch', 'studentStageRecord.courseStage',
            'certificateTemplate', 'deliveries.deliveredBy', 'reissueRequests.requester', 'reissueRequests.decisionMaker',
            'reissueRequests.issuer', 'reissueRequests.delivery', 'latestReissue.delivery',
        ])->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 15), ['*'], 'page', (int) ($filters['page'] ?? 1));
        $page->setCollection($page->getCollection()->map(fn (Certificate $certificate) => $this->row($certificate, $stage, $user)));

        return [...self::pageData($page), 'counts' => $this->counts(array_diff_key($filters, ['document_type' => true]), $user)];
    }

    public static function pageData(LengthAwarePaginator $page): array
    {
        return ['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]];
    }

    private function row(Certificate $certificate, string $stage, User $user): array
    {
        $enrollment = $certificate->enrollment ?? $certificate->studentStageRecord->enrollment;
        $latest = $certificate->latestReissue;
        $cycle = $latest !== null && $latest->getRawOriginal('status') === 'issued' && $latest->delivery === null
            ? $latest
            : $certificate->reissueRequests->filter(fn ($request) => $request->delivery !== null)->sortByDesc('id')->first();
        $templates = $enrollment->course->certificateTemplates->filter(fn (CertificateTemplate $template) => $template->is_active
            && $template->institute_id === $enrollment->course->institute_id && $template->getRawOriginal('document_type') === $certificate->document_type)
            ->map(fn (CertificateTemplate $template) => ['id' => $template->id, 'name' => $template->name, 'version_number' => $template->version_number,
                'is_default' => $template->is_default, 'file_available' => Storage::disk('local')->exists($template->template_file_path)])->values();
        $available = $templates->where('file_available', true);
        $document = $this->documents->currentDocument($certificate, $cycle);
        if ($stage === 'ready' && $document !== null && ! $available->contains(fn ($template) => $template['id'] === $document['template']['id'] && $template['version_number'] === $document['template']['version_number'])) {
            $document = null;
        }
        $selected = $document['template']['id'] ?? $available->firstWhere('id', $certificate->certificate_template_id)['id']
            ?? $available->firstWhere('is_default', true)['id'] ?? ($available->count() === 1 ? $available->first()['id'] : null);
        $can = fn (string $permission): bool => $this->permissions->allows($user, $permission);
        $canPrint = $can('academy.certificates.print') && ($cycle === null || $can('academy.certificate_reissues.issue'));
        $openApplication = $latest !== null && in_array($latest->getRawOriginal('status'), ['requested', 'under_review', 'approved', 'processing', 'issued'], true);
        $printedAt = ($cycle ?? $certificate)->printed_at?->toIso8601String();
        $delivery = $cycle?->delivery ?? $certificate->deliveries->whereNull('certificate_reissue_request_id')->first();

        return [
            'key' => $certificate->id.':'.($cycle?->id ?? 'original'), 'certificate_id' => $certificate->id,
            'document_type' => $certificate->document_type, 'cycle' => $cycle === null ? 'original' : 'reissue', 'reissue_request_id' => $cycle?->id,
            'student' => $enrollment->student->only(['id', 'full_name', 'student_code', 'phone']),
            'enrollment_id' => $enrollment->id, 'enrollment_code' => $enrollment->enrollment_code,
            'course' => $enrollment->course->only(['id', 'code', 'name']), 'branch' => $enrollment->branch?->only(['id', 'name']),
            'batch' => $enrollment->batch?->only(['id', 'code', 'name']),
            'stage_record_id' => $certificate->student_stage_record_id, 'semester' => $certificate->studentStageRecord?->courseStage?->only(['id', 'code', 'name', 'sequence_number']),
            'issued_on' => $certificate->issued_on?->toDateString(), 'cycle_issued_at' => $cycle?->reissued_at?->toIso8601String() ?? $certificate->issued_on?->toDateString(),
            'printed_at' => $printedAt, 'delivered_at' => $delivery?->delivered_at?->toIso8601String() ?? $certificate->delivered_at?->toIso8601String(),
            'status' => $stage === 'ready' ? 'issued' : 'delivered', 'certificate' => $this->records->certificate($certificate),
            'reissue' => $latest === null ? null : $this->records->application($latest), 'templates' => $templates->all(), 'selected_template_id' => $selected,
            'document' => $document, 'history_documents' => $this->documents->historyDocuments($certificate),
            'available_actions' => ['preview' => $stage === 'delivered' ? $document !== null : $canPrint && $available->isNotEmpty(),
                'print' => $stage === 'ready' && $canPrint && $available->isNotEmpty(), 'download' => $stage === 'ready' && $canPrint && $available->isNotEmpty(),
                'deliver' => $stage === 'ready' && $printedAt !== null && $can($cycle === null ? 'academy.certificates.deliver' : 'academy.certificate_reissues.deliver'),
                'request_reissue' => $stage === 'delivered' && ! $openApplication && $can('academy.certificate_reissues.request'),
                'review' => $latest?->getRawOriginal('status') === 'requested' && $can('academy.certificate_reissues.review'),
                'decide' => $latest !== null && in_array($latest->getRawOriginal('status'), ['requested', 'under_review'], true) && $can('academy.certificate_reissues.decide'),
                'issue_reissue' => $latest?->getRawOriginal('status') === 'approved' && $can('academy.certificate_reissues.issue')],
            'blocked_reason' => $stage === 'ready' && $available->isEmpty() ? 'No active template file uploaded for this document type.' : null,
        ];
    }
}
