<?php

namespace App\Modules\Academy\Services\ExamControl;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\ExamRecord;
use App\Models\Academy\StudentStageHistory;
use App\Models\Academy\StudentStageRecord;
use App\Models\Institute\Branch;
use App\Models\Security\User;
use App\Modules\Academy\Services\AcademicProgress\AcademicProgressService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExamControlService
{
    public function __construct(private AcademicProgressService $academics) {}

    /** @return array<int, array<string, mixed>> */
    public function batches(?User $user, ?string $search = null): array
    {
        $branchInstituteId = $user !== null && ! $user->is_super_admin
            ? Branch::query()->whereKey($user->branch_id ?? 0)->value('institute_id')
            : null;
        $courses = Course::query()
            ->when($user !== null && ! $user->is_super_admin, fn (Builder $query) => $query->where('institute_id', $branchInstituteId ?? 0))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'duration_months']);

        $batches = Batch::query()
            ->with(['course:id,name,duration_months', 'branch:id,name'])
            ->when($user !== null && ! $user->is_super_admin, fn (Builder $query) => $query->where('branch_id', $user->branch_id ?? 0))
            ->when(filled($search), fn (Builder $query) => $query->where(function (Builder $searchQuery) use ($search): void {
                $searchQuery->where('name', 'ilike', '%'.trim((string) $search).'%')
                    ->orWhere('code', 'ilike', '%'.trim((string) $search).'%');
            }))
            ->orderByDesc('starts_on')
            ->get();

        return [
            'courses' => $courses->map(fn (Course $course): array => [
                'id' => $course->id,
                'code' => $course->code,
                'name' => $course->name,
                'duration_months' => $course->duration_months,
            ])->all(),
            'batches' => $batches->map(fn (Batch $batch): array => [
                'id' => $batch->id,
                'course_id' => $batch->course_id,
                'code' => $batch->code,
                'name' => $batch->name,
                'status' => $batch->getRawOriginal('status'),
                'starts_on' => $batch->getRawOriginal('starts_on'),
                'expected_ends_on' => $batch->getRawOriginal('expected_ends_on'),
                'course' => [
                    'id' => $batch->course->id,
                    'name' => $batch->course->name,
                    'duration_months' => $batch->course->duration_months,
                ],
                'branch' => ['id' => $batch->branch->id, 'name' => $batch->branch->name],
            ])->all(),
        ];
    }

    /** @param array{course_id?: int|null, batch_id?: int|null, student_id?: int|null, search?: string|null, page?: int, per_page?: int} $filters */
    public function students(array $filters, ?User $user): LengthAwarePaginator
    {
        $enrollments = Enrollment::query()
            ->when(filled($filters['course_id'] ?? null), fn (Builder $query) => $query->where('course_id', (int) $filters['course_id']))
            ->when(filled($filters['batch_id'] ?? null), function (Builder $query) use ($filters, $user): void {
                $batchId = (int) $filters['batch_id'];
                // Scope the chosen batch before applying its roster filter to prevent cross-branch access.
                Batch::query()
                    ->when($user !== null && ! $user->is_super_admin, fn (Builder $batchQuery) => $batchQuery->where('branch_id', $user->branch_id ?? 0))
                    ->findOrFail($batchId);
                $query->where('batch_id', $batchId);
            })
            ->when($user !== null && ! $user->is_super_admin, fn (Builder $query) => $query->where('branch_id', $user->branch_id ?? 0))
            ->whereIn('status', ['enrolled', 'ongoing', 'on_hold', 'completed'])
            ->when(filled($filters['student_id'] ?? null), fn (Builder $query) => $query->where('student_id', (int) $filters['student_id']))
            ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                $term = trim((string) $filters['search']);
                $partialTerm = '%'.mb_strtolower($term).'%';

                // Staff use public student codes, numeric student IDs, names, or roster enrollment codes.
                $query->where(function (Builder $searchQuery) use ($term, $partialTerm): void {
                    $searchQuery->whereHas('student', function (Builder $studentQuery) use ($term, $partialTerm): void {
                        $studentQuery->whereRaw('LOWER(student_code) LIKE ?', [$partialTerm])
                            ->orWhereRaw('LOWER(full_name) LIKE ?', [$partialTerm]);

                        if (ctype_digit($term)) {
                            $studentQuery->orWhereKey((int) $term);
                        }
                    })->orWhereRaw('LOWER(enrollments.enrollment_code) LIKE ?', [$partialTerm]);
                });
            })
            ->with([
                'student:id,student_code,full_name,phone,status',
                'course:id,name,duration_months',
                'batch:id,name,starts_on',
                'stageRecords.courseStage:id,course_id,code,name,sequence_number,requires_exam,is_mandatory',
                'stageRecords.examRecords' => fn ($query) => $query->orderByDesc('attempt_number'),
            ])
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 15));

        $enrollments->getCollection()->transform(function (Enrollment $enrollment): array {
            $durationAnchor = $enrollment->getRawOriginal('starts_on')
                ?: $enrollment->batch?->getRawOriginal('starts_on');
            $eligibleOn = $durationAnchor === null
                ? null
                : Carbon::parse((string) $durationAnchor)->addMonthsNoOverflow((int) $enrollment->course->duration_months)->toDateString();
            $durationComplete = $eligibleOn !== null && ! Carbon::parse($eligibleOn)->isFuture();

            return [
                'enrollment_id' => $enrollment->id,
                'enrollment_code' => $enrollment->enrollment_code,
                'status' => $enrollment->getRawOriginal('status'),
                'student' => [
                    'id' => $enrollment->student->id,
                    'student_code' => $enrollment->student->student_code,
                    'full_name' => $enrollment->student->full_name,
                    'phone' => $enrollment->student->phone,
                ],
                'course' => ['id' => $enrollment->course->id, 'name' => $enrollment->course->name],
                'duration' => [
                    'months' => $enrollment->course->duration_months,
                    'starts_on' => $durationAnchor,
                    'eligible_on' => $eligibleOn,
                    'completed' => $durationComplete,
                ],
                'stages' => $enrollment->stageRecords->sortBy(fn (StudentStageRecord $stage) => $stage->courseStage->sequence_number)
                    ->values()
                    ->map(function (StudentStageRecord $stage) use ($enrollment, $durationAnchor, $eligibleOn, $durationComplete): array {
                        $eligibility = $this->academics->examEligibility($enrollment, $stage);
                        $latest = $stage->examRecords
                            ->sortByDesc('attempt_number')
                            ->first();
                        $eligibleNow = $eligibility['eligible'] && $durationComplete;

                        return [
                            'stage_record_id' => $stage->id,
                            'stage' => [
                                'id' => $stage->courseStage->id,
                                'code' => $stage->courseStage->code,
                                'name' => $stage->courseStage->name,
                                'requires_exam' => $stage->courseStage->requires_exam,
                            ],
                            'stage_status' => $stage->getRawOriginal('status'),
                            'exam_eligibility' => [
                                'eligible' => $eligibleNow,
                                'reasons' => array_values(array_unique(array_merge(
                                    $eligibility['reasons'],
                                    $durationComplete ? [] : ['The course duration is not complete.'],
                                ))),
                                'duration' => [
                                    'months' => $enrollment->course->duration_months,
                                    'starts_on' => $durationAnchor,
                                    'eligible_on' => $eligibleOn,
                                    'completed' => $durationComplete,
                                ],
                            ],
                            'exam_status' => $this->displayStatus($latest, $eligibleNow),
                            'can_schedule' => $eligibleNow && ($latest === null || in_array($latest->getRawOriginal('result_status'), ['failed', 'incomplete'], true)),
                            'latest_exam' => $latest?->toArray(),
                            'attempts' => $stage->examRecords->sortBy('attempt_number')->values(),
                        ];
                    })->all(),
            ];
        });

        return $enrollments;
    }

    /** Build a student record search query without requiring course or batch filters. */

    /** Return batch-wide exam tracking totals, independent of the roster's current page. */
    public function summary(int $batchId, ?User $user): array
    {
        Batch::query()
            ->when($user !== null && ! $user->is_super_admin, fn (Builder $query) => $query->where('branch_id', $user->branch_id ?? 0))
            ->findOrFail($batchId);

        $enrollmentIds = Enrollment::query()
            ->where('batch_id', $batchId)
            ->when($user !== null && ! $user->is_super_admin, fn (Builder $query) => $query->where('branch_id', $user->branch_id ?? 0))
            ->whereIn('status', ['enrolled', 'ongoing', 'on_hold', 'completed'])
            ->select('id');
        $stages = StudentStageRecord::query()->whereIn('enrollment_id', $enrollmentIds);

        $passedStageCount = (clone $stages)->whereExists(function ($query): void {
            $query->selectRaw('1')
                ->from('exam_records as latest_exam')
                ->whereColumn('latest_exam.student_stage_record_id', 'student_stage_records.id')
                ->whereRaw('latest_exam.attempt_number = (SELECT MAX(previous_exam.attempt_number) FROM exam_records AS previous_exam WHERE previous_exam.student_stage_record_id = student_stage_records.id)')
                ->where('latest_exam.result_status', 'passed');
        })->count();

        return [
            'students' => (clone $enrollmentIds)->count(),
            'exam_stages' => (clone $stages)->count(),
            'passed_exams' => $passedStageCount,
        ];
    }

    /** @param array<string, mixed> $data */
    public function updateStatus(StudentStageRecord $stage, array $data): array
    {
        $status = (string) $data['status'];
        // Prevent staff assigned to one branch from changing another branch's exam records.
        $user = auth()->user();
        $stage = StudentStageRecord::query()
            ->whereKey($stage->id)
            ->when($user !== null && ! $user->is_super_admin, fn (Builder $query) => $query->whereHas('enrollment', fn (Builder $enrollmentQuery) => $enrollmentQuery->where('branch_id', $user->branch_id ?? 0)))
            ->firstOrFail();
        $enrollment = $stage->enrollment()->with(['course', 'batch'])->firstOrFail();
        if ($user !== null && ! $user->is_super_admin && (int) $user->branch_id !== (int) $enrollment->branch_id) {
            abort(404);
        }

        $eligibility = $this->academics->examEligibility($enrollment, $stage);

        return DB::transaction(function () use ($stage, $status, $data, $eligibility): array {
            $lockedStage = StudentStageRecord::query()->whereKey($stage->id)->lockForUpdate()->firstOrFail();
            $latestExam = $lockedStage->examRecords()->orderByDesc('attempt_number')->lockForUpdate()->first();
            $oldStatus = $latestExam
                ? $this->displayStatus($latestExam, $eligibility['eligible'])
                : null;
            $startsNewAttempt = $latestExam === null
                || $status === 'retake'
                || ($status === 'eligible' && $latestExam->getRawOriginal('result_status') !== 'pending');
            $attemptStatus = match ($status) {
                'eligible', 'retake' => 'scheduled',
                'absent' => 'absent',
                default => 'appeared',
            };
            $resultStatus = in_array($status, ['passed', 'failed', 'incomplete'], true)
                ? $status
                : 'pending';
            $examFields = [
                'attempt_status' => $attemptStatus,
                'exam_name' => $data['exam_name'] ?? $latestExam?->exam_name ?? 'Manual status update',
                'exam_date' => $data['exam_date'] ?? $latestExam?->getRawOriginal('exam_date') ?? now()->toDateString(),
                'total_marks' => $data['total_marks'] ?? $latestExam?->getRawOriginal('total_marks'),
                'obtained_marks' => $data['obtained_marks'] ?? $latestExam?->getRawOriginal('obtained_marks'),
                'grade' => $data['grade'] ?? $latestExam?->grade,
                'result_status' => $resultStatus,
                'result_published_on' => in_array($status, ['passed', 'failed', 'incomplete'], true)
                    ? now()->toDateString()
                    : null,
                'remarks' => $data['remarks'] ?? $latestExam?->remarks,
            ];

            if ($startsNewAttempt) {
                $attempt = $lockedStage->examRecords()->create([
                    ...$examFields,
                    'attempt_number' => (int) $lockedStage->examRecords()->max('attempt_number') + 1,
                ]);
            } else {
                $latestExam->update($examFields);
                $attempt = $latestExam->refresh();
            }

            // Manual status changes remain auditable even when staff bypass eligibility checks.
            $this->recordStatusHistory($lockedStage, $attempt, $status, $oldStatus, $data['remarks'] ?? null);

            return ['status' => $status, 'exam' => $attempt->fresh(), 'eligibility' => $eligibility];
        });
    }

    private function displayStatus(?ExamRecord $exam, bool $eligible): string
    {
        if ($exam === null) {
            return $eligible ? 'eligible' : 'not_eligible';
        }
        if ($exam->getRawOriginal('attempt_status') === 'absent') {
            return 'absent';
        }
        if ($exam->getRawOriginal('result_status') !== 'pending') {
            return $exam->getRawOriginal('result_status');
        }
        if ($exam->getRawOriginal('attempt_status') === 'appeared') {
            return 'pending_result';
        }

        return $eligible ? 'eligible' : 'not_eligible';
    }

    private function recordStatusHistory(
        StudentStageRecord $stage,
        ExamRecord $exam,
        string $newStatus,
        ?string $oldStatus,
        ?string $reason,
    ): void {
        StudentStageHistory::query()->create([
            'enrollment_id' => $stage->enrollment_id,
            'student_stage_record_id' => $stage->id,
            'actor_user_id' => auth()->id(),
            'event_type' => 'exam_control_status_changed',
            'old_values' => ['status' => $oldStatus],
            'new_values' => ['status' => $newStatus, 'exam_record_id' => $exam->id],
            'reason' => $reason,
        ]);
    }
}
