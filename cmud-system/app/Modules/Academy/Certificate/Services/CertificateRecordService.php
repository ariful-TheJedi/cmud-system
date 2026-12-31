<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Batch;
use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Models\Institute\Branch;
use App\Models\Security\User;
use App\Modules\Finance\Services\StudentFinance\StudentFinancialOverviewService;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use App\Support\Access\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/** Read-only certificate roster and the enrollment evidence staff reviews manually. */
class CertificateRecordService
{
    public function __construct(
        private readonly CertificateAccessService $access,
        private readonly StudentFinancialOverviewService $finances,
        private readonly InstituteProfile $instituteProfile,
    ) {}

    /** @return array<string, mixed> Institute-wide course filter with branch-scoped batch and roster access. */
    public function options(User $user): array
    {
        $visibleBranchIds = BranchAccess::ids($user);
        $branchIds = $visibleBranchIds === null
            ? Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->where('is_active', true)->pluck('id')
            : collect($visibleBranchIds);
        // Match Exam Control: offer the whole institute course catalog in the filter.
        // Student roster records remain restricted by CertificateAccessService below.
        $courseIds = Course::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->pluck('id');
        $courses = Course::query()->whereIn('id', $courseIds)->orderBy('name')->get(['id', 'code', 'name', 'certificate_only']);
        $batches = Batch::query()->whereIn('course_id', $courseIds)->whereIn('branch_id', $branchIds)->orderBy('name')->get(['id', 'course_id', 'code', 'name']);

        return [
            'branches' => Branch::query()->whereIn('id', $branchIds)->orderBy('name')->get(['id', 'name'])->toArray(),
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => (int) $course->id,
                'code' => $course->code,
                'name' => $course->name,
                'certificate_only' => (bool) $course->certificate_only,
            ])->all(),
            'batches' => $batches->map(fn (Batch $batch): array => [
                'id' => (int) $batch->id,
                'course_id' => (int) $batch->course_id,
                'code' => $batch->code,
                'name' => $batch->name,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function roster(array $filters, User $user): LengthAwarePaginator
    {
        $page = StudentStageRecord::query()
            ->whereHas('enrollment', fn (Builder $query) => $this->access->scopeEnrollments($query, $user))
            // Passing the latest exam makes the student eligible; the optional semester flag must not hide them.
            ->whereHas('courseStage', fn (Builder $stage) => $stage->where('is_active', true)->where('requires_exam', true))
            ->where('status', 'completed')
            ->whereHas('latestExam', fn (Builder $exam) => $exam->where('result_status', 'passed'))
            ->whereHas('enrollment', fn (Builder $enrollment) => $enrollment->where(function (Builder $eligibleStudent): void {
                $eligibleStudent->whereHas('course', fn (Builder $course) => $course->whereRaw("UPPER(REPLACE(code, '-', '')) NOT LIKE ?", ['ADMU%']))
                    ->orWhereHas('student', fn (Builder $student) => $student->where('is_admu', true));
            }))
            ->when(filled($filters['course_id'] ?? null), fn (Builder $stage) => $stage->whereHas('enrollment', fn (Builder $enrollment) => $enrollment->where('course_id', $filters['course_id'])))
            ->when(filled($filters['batch_id'] ?? null), fn (Builder $stage) => $stage->where('batch_id', $filters['batch_id']))
            ->when(filled($filters['branch_id'] ?? null), fn (Builder $stage) => $stage->whereHas('enrollment', fn (Builder $enrollment) => $enrollment->where('branch_id', $filters['branch_id'])))
            ->when(filled($filters['search'] ?? null), function (Builder $stage) use ($filters): void {
                $search = trim((string) $filters['search']);
                $term = '%'.mb_strtolower($search).'%';
                $stage->where(function (Builder $candidate) use ($term, $search): void {
                    $candidate->whereHas('enrollment', fn (Builder $enrollment) => $enrollment->where(function (Builder $query) use ($term, $search): void {
                        $query->whereRaw('LOWER(enrollment_code) LIKE ?', [$term])->orWhereHas('student', fn (Builder $student) => $student->where(function (Builder $student) use ($term, $search): void {
                            $student->whereRaw('LOWER(student_code) LIKE ?', [$term])
                                ->orWhereRaw('LOWER(full_name) LIKE ?', [$term])
                                ->orWhereRaw('phone LIKE ?', ['%'.$search.'%']);
                        }));
                    }));
                    if (ctype_digit($search)) {
                        $candidate->orWhereHas('enrollment.student', fn (Builder $student) => $student->whereKey((int) $search));
                    }
                });
            })
            ->with([
                'enrollment.student:id,student_code,full_name', 'enrollment.course:id,code,name,institute_id,certificate_only',
                'enrollment.branch:id,name', 'enrollment.batch:id,code,name,starts_on,expected_ends_on,actual_ends_on',
                'enrollment.stageRecords.courseStage', 'enrollment.stageRecords.latestExam',
                'batch:id,code,name', 'courseStage', 'latestExam', 'certificates.reissueRequests',
            ])
            ->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 15), ['*'], 'page', (int) ($filters['page'] ?? 1));
        $rows = $page->getCollection()->map(fn (StudentStageRecord $stage): array => $this->rosterRow($stage));

        $paginator = new LengthAwarePaginator($rows, $page->total(), $page->perPage(), $page->currentPage(), $page->getOptions());

        return $paginator;
    }

    /** @return array<string, int> Certificate header counts follow the user's branch scope, independent of roster filters. */
    public function summary(User $user): array
    {
        $certificateQuery = Certificate::query()->where(function (Builder $certificate) use ($user): void {
            $certificate->whereHas('enrollment', fn (Builder $enrollment) => $this->access->scopeEnrollments($enrollment, $user))
                ->orWhereHas('studentStageRecord.enrollment', fn (Builder $enrollment) => $this->access->scopeEnrollments($enrollment, $user));
        });

        return [
            'total_certificates' => (clone $certificateQuery)->count(),
            'awaiting_collection' => (clone $certificateQuery)->where('status', 'issued')->count(),
            'reissue_actions' => CertificateReissueRequest::query()->whereHas('originalCertificate', function (Builder $certificate) use ($user): void {
                $certificate->where(function (Builder $owned) use ($user): void {
                    $owned->whereHas('enrollment', fn (Builder $enrollment) => $this->access->scopeEnrollments($enrollment, $user))
                        ->orWhereHas('studentStageRecord.enrollment', fn (Builder $enrollment) => $this->access->scopeEnrollments($enrollment, $user));
                });
            })->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function rosterRow(StudentStageRecord $stage): array
    {
        $enrollment = $stage->enrollment;
        $financialSummary = $this->finances->forEnrollment($enrollment);

        return [
            'student' => $stage->enrollment->student->only(['id', 'student_code', 'full_name']),
            'enrollment_id' => $stage->enrollment_id,
            'enrollment_code' => $stage->enrollment->enrollment_code,
            // Keep the roster actionable: staff can inspect the enrollment evidence before opening issue.
            'enrollment' => [
                'status' => $enrollment->getRawOriginal('status'),
                'enrollment_date' => $this->date($enrollment->getRawOriginal('enrollment_date')),
                'starts_on' => $this->date($enrollment->getRawOriginal('starts_on')),
                'expected_completion_on' => $this->date($enrollment->getRawOriginal('expected_completion_on')),
                'completed_on' => $this->date($enrollment->getRawOriginal('completed_on')),
                'batch' => $enrollment->batch,
                'financial_summary' => $financialSummary,
            ],
            'course' => $stage->enrollment->course->only(['id', 'code', 'name', 'certificate_only']),
            'branch' => $stage->enrollment->branch?->only(['id', 'name']),
            'batch' => $stage->batch?->only(['id', 'code', 'name']),
            'stage_record_id' => $stage->id,
            'semester' => $stage->courseStage->only(['id', 'code', 'name', 'sequence_number']),
            'latest_exam' => $stage->latestExam,
            'eligible' => true,
            'already_issued' => $stage->certificates->contains(fn (Certificate $certificate) => in_array($certificate->getRawOriginal('status'), ['issued', 'delivered'], true)),
            'certificates' => $stage->certificates->map(function (Certificate $certificate): array {
                $deliveries = $certificate->deliveries->sortBy('delivered_at')->map(fn ($delivery): array => [
                    'type' => $delivery->certificate_reissue_request_id === null ? 'original' : 'reissue',
                    'delivered_at' => $this->timestamp($delivery->getRawOriginal('delivered_at')),
                ])->values()->all();

                // Older certificates stored the original handover directly on the certificate row.
                if ($certificate->delivered_at !== null && ! $certificate->deliveries->contains(fn ($delivery) => $delivery->certificate_reissue_request_id === null)) {
                    array_unshift($deliveries, [
                        'type' => 'original',
                        'delivered_at' => $this->timestamp($certificate->getRawOriginal('delivered_at')),
                    ]);
                }

                return [
                    ...$certificate->only(['id', 'document_type', 'certificate_number', 'status', 'issued_on']),
                    'workflow_status' => $this->workflowStatus($certificate),
                    'printed_at' => $this->timestamp($certificate->getRawOriginal('printed_at')),
                    'deliveries' => $deliveries,
                    'reissue_history' => $certificate->reissueRequests->sortBy('id')->map(fn (CertificateReissueRequest $request): array => [
                        'id' => $request->id,
                        'status' => $request->getRawOriginal('status'),
                        'requested_at' => $this->timestamp($request->getRawOriginal('requested_at')),
                        'reissued_at' => $this->timestamp($request->getRawOriginal('reissued_at')),
                        'printed_at' => $this->timestamp($request->getRawOriginal('printed_at')),
                        'delivered_at' => $request->delivery === null ? null : $this->timestamp($request->delivery->getRawOriginal('delivered_at')),
                    ])->values()->all(),
                ];
            })->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function enrollment(int $id, User $user): array
    {
        $enrollment = $this->access->enrollment($id, $user);
        $enrollment->load(['student:id,student_code,full_name', 'course:id,code,name,institute_id', 'branch:id,name', 'batch:id,code,name,starts_on,expected_ends_on,actual_ends_on', 'stageRecords.courseStage', 'stageRecords.latestExam', 'stageRecords.examRecords']);
        $certificates = Certificate::query()->where(fn (Builder $certificate) => $certificate->where('enrollment_id', $id)
            ->orWhereHas('studentStageRecord', fn (Builder $stage) => $stage->where('enrollment_id', $id)))->orderBy('id')->get();

        return [
            'student' => $enrollment->student->only(['id', 'student_code', 'full_name']),
            'enrollment' => [
                'id' => $enrollment->id, 'enrollment_code' => $enrollment->enrollment_code,
                'status' => $enrollment->getRawOriginal('status'), 'course' => $enrollment->course->only(['id', 'code', 'name']),
                'branch' => $enrollment->branch?->only(['id', 'name']), 'batch' => $enrollment->batch,
                'enrollment_date' => $this->date($enrollment->getRawOriginal('enrollment_date')),
                'starts_on' => $this->date($enrollment->getRawOriginal('starts_on')),
                'expected_completion_on' => $this->date($enrollment->getRawOriginal('expected_completion_on')),
                'completed_on' => $this->date($enrollment->getRawOriginal('completed_on')),
            ],
            // Financial information is evidence for staff, never a payment-based action gate.
            'financial_summary' => $this->finances->forEnrollment($enrollment, $user),
            'semesters' => $enrollment->stageRecords->map(fn (StudentStageRecord $stage): array => [
                'stage_record_id' => $stage->id, 'semester' => $stage->courseStage,
                'status' => $stage->getRawOriginal('status'), 'started_on' => $this->date($stage->getRawOriginal('started_on')),
                'completed_on' => $this->date($stage->getRawOriginal('completed_on')), 'latest_exam' => $stage->latestExam,
                'exam_history' => $stage->examRecords->sortBy('attempt_number')->values(),
            ])->all(),
            'certificate_templates' => CertificateTemplate::query()->where('course_id', $enrollment->course_id)
                ->where('category', 'academic')
                ->where('institute_id', $enrollment->course->institute_id)->where('is_active', true)
                ->orderByDesc('version_number')->get(['id', 'name', 'version_number']),
            'certificates' => $certificates->map(fn (Certificate $certificate) => $this->certificate($certificate))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function show(int $id, User $user): array
    {
        $certificate = $this->access->certificate($id, $user);
        $owner = $this->access->owner($certificate, $user);

        return ['certificate' => $this->certificate($certificate), 'enrollment_context' => $this->enrollment((int) $owner->id, $user)];
    }

    /** @return array<string, mixed> */
    public function certificate(Certificate $certificate): array
    {
        $certificate->loadMissing(['certificateTemplate:id,name,version_number', 'deliveries.deliveredBy:id,name', 'reissueRequests.requester:id,name', 'reissueRequests.decisionMaker:id,name', 'reissueRequests.issuer:id,name', 'reissueRequests.delivery']);
        $deliveries = $certificate->deliveries->sortBy('delivered_at')->map(fn ($delivery): array => [
            'id' => $delivery->id, 'certificate_reissue_request_id' => $delivery->certificate_reissue_request_id,
            'type' => $delivery->certificate_reissue_request_id === null ? 'original' : 'reissue',
            'delivered_at' => $this->timestamp($delivery->getRawOriginal('delivered_at')), 'received_by' => $delivery->received_by,
            'delivered_by' => $delivery->deliveredBy?->only(['id', 'name']), 'delivery_method' => $delivery->delivery_method,
            'delivery_reference' => $delivery->delivery_reference, 'notes' => $delivery->notes,
        ])->values()->all();
        // Existing certificate delivery fields remain readable without silently backfilling records.
        if ($certificate->delivered_at !== null && ! $certificate->deliveries->contains(fn ($row) => $row->certificate_reissue_request_id === null)) {
            array_unshift($deliveries, [
                'id' => null, 'type' => 'original', 'legacy_record' => true, 'certificate_reissue_request_id' => null,
                'delivered_at' => $this->timestamp($certificate->getRawOriginal('delivered_at')), 'received_by' => $certificate->received_by,
                'delivered_by' => null, 'delivery_method' => $certificate->delivery_method, 'delivery_reference' => $certificate->delivery_reference,
            ]);
        }

        return [
            'id' => $certificate->id, 'enrollment_id' => $certificate->enrollment_id, 'stage_record_id' => $certificate->student_stage_record_id,
            'document_type' => $certificate->document_type,
            'certificate_number' => $certificate->certificate_number, 'recipient_name' => $certificate->recipient_name,
            'course_title' => $certificate->course_title, 'template' => $certificate->certificateTemplate,
            'status' => $certificate->getRawOriginal('status'), 'workflow_status' => $this->workflowStatus($certificate),
            'issued_on' => $this->date($certificate->getRawOriginal('issued_on')), 'notes' => $certificate->notes,
            'printed_at' => $this->timestamp($certificate->getRawOriginal('printed_at')),
            'deliveries' => $deliveries,
            'reissue_history' => $certificate->reissueRequests->sortBy('id')->map(fn (CertificateReissueRequest $request) => $this->application($request))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function application(CertificateReissueRequest $request): array
    {
        $request->loadMissing(['requester:id,name', 'decisionMaker:id,name', 'issuer:id,name', 'delivery']);

        return [
            'id' => $request->id, 'certificate_id' => $request->original_certificate_id,
            'status' => $request->getRawOriginal('status'),
            'display_status' => $request->getRawOriginal('status') === 'issued' ? 'reissued' : $request->getRawOriginal('status'),
            'reason' => $request->reason, 'requested_at' => $this->timestamp($request->getRawOriginal('requested_at')),
            'requested_by' => $request->requester?->only(['id', 'name']),
            'decision_at' => $this->timestamp($request->getRawOriginal('decision_at')), 'decision_note' => $request->decision_note,
            'decided_by' => $request->decisionMaker?->only(['id', 'name']),
            'reissued_at' => $this->timestamp($request->getRawOriginal('reissued_at')), 'reissued_by' => $request->issuer?->only(['id', 'name']),
            'printed_at' => $this->timestamp($request->getRawOriginal('printed_at')),
            'delivery_id' => $request->delivery?->id,
        ];
    }

    private function workflowStatus(Certificate $certificate): string
    {
        $latest = $certificate->reissueRequests->sortByDesc('id')->first();

        return $latest === null ? ($certificate->getRawOriginal('status') === 'issued' && $certificate->printed_at !== null ? 'printed' : $certificate->getRawOriginal('status')) : match ($latest->getRawOriginal('status')) {
            'requested' => 'reissue_requested', 'issued' => $latest->printed_at !== null ? 'reissue_printed' : 'reissued', 'delivered' => 'reissue_delivered',
            'rejected' => 'reissue_rejected', 'cancelled' => 'reissue_cancelled', default => $latest->getRawOriginal('status'),
        };
    }

    private function date(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toDateString();
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toIso8601String();
    }
}
