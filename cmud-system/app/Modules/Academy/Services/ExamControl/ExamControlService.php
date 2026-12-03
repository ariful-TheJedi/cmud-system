<?php

namespace App\Modules\Academy\Services\ExamControl;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\ExamRecord;
use App\Models\Academy\StudentStageRecord;
use App\Models\Institute\Branch;
use App\Models\Security\User;
use App\Modules\Academy\Services\AcademicProgress\AcademicProgressService;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class ExamControlService
{
    public function __construct(
        private AcademicProgressService $academics,
        private InstituteProfile $instituteProfile,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function batches(?User $user, ?string $search = null): array
    {
        $branchInstituteId = $user !== null && ! $user->is_super_admin
            ? Branch::query()->whereKey($user->branch_id ?? 0)->value('institute_id')
            : null;
        $courses = Course::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->when($user !== null && ! $user->is_super_admin, fn (Builder $query) => $query->where('institute_id', $branchInstituteId ?? 0))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'duration_months']);

        $batches = Batch::query()
            ->with(['course:id,name,duration_months', 'branch:id,name'])
            ->whereHas('course', fn (Builder $query) => $query->where('institute_id', $this->instituteProfile->id() ?? 0))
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
        $category = $filters['exam_status'] ?? null;
        $matchingIds = $category ? $this->rosterStatistics($filters, $user)['matches'][$category] : null;
        $enrollments = $this->rosterQuery($filters, $user)
            ->when($matchingIds !== null, fn (Builder $query) => $query->whereIn('id', $matchingIds))
            ->with([
                'student:id,student_code,full_name,phone,status',
                'course:id,code,name,duration_months',
                'course.stages' => fn ($query) => $query->where('is_active', true)->where('requires_exam', true)->orderBy('sequence_number'),
                'branch:id,name',
                'batch:id,code,name,starts_on,expected_ends_on',
                'stageRecords.courseStage:id,course_id,code,name,sequence_number,requires_exam,is_mandatory',
                'stageRecords.examRecords' => fn ($query) => $query->orderByDesc('attempt_number'),
            ])
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 15));

        $enrollments->getCollection()->transform(function (Enrollment $enrollment) use ($category): array {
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
                'enrollment_date' => $enrollment->getRawOriginal('enrollment_date'),
                'starts_on' => $enrollment->getRawOriginal('starts_on'),
                'expected_completion_on' => $enrollment->getRawOriginal('expected_completion_on'),
                'completed_on' => $enrollment->getRawOriginal('completed_on'),
                'student' => [
                    'id' => $enrollment->student->id,
                    'student_code' => $enrollment->student->student_code,
                    'full_name' => $enrollment->student->full_name,
                    'phone' => $enrollment->student->phone,
                ],
                'course' => [
                    'id' => $enrollment->course->id,
                    'code' => $enrollment->course->code,
                    'name' => $enrollment->course->name,
                ],
                'branch' => ['id' => $enrollment->branch->id, 'name' => $enrollment->branch->name],
                'batch' => $enrollment->batch === null ? null : [
                    'id' => $enrollment->batch->id,
                    'code' => $enrollment->batch->code,
                    'name' => $enrollment->batch->name,
                    'starts_on' => $enrollment->batch->getRawOriginal('starts_on'),
                    'expected_ends_on' => $enrollment->batch->getRawOriginal('expected_ends_on'),
                ],
                'duration' => [
                    'months' => $enrollment->course->duration_months,
                    'starts_on' => $durationAnchor,
                    'eligible_on' => $eligibleOn,
                    'completed' => $durationComplete,
                ],
                'stages' => $enrollment->course->stages
                    ->map(function ($courseStage) use ($enrollment, $durationAnchor, $eligibleOn, $durationComplete): array {
                        $stage = $enrollment->stageRecords->firstWhere('course_stage_id', $courseStage->id);
                        if ($stage === null) {
                            return [
                                'stage_record_id' => null,
                                'stage' => ['id' => $courseStage->id, 'code' => $courseStage->code, 'name' => $courseStage->name, 'requires_exam' => true],
                                'stage_status' => 'not_recorded',
                                'exam_eligibility' => [
                                    'eligible' => false,
                                    'reasons' => ['Semester progress has not been recorded for this enrollment.'],
                                    'duration' => ['months' => $enrollment->course->duration_months, 'starts_on' => $durationAnchor, 'eligible_on' => $eligibleOn, 'completed' => $durationComplete],
                                ],
                                'exam_status' => 'not_assessed',
                                'can_schedule' => true,
                                'latest_exam' => null,
                                'attempts' => [],
                            ];
                        }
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
                            // Eligibility checks are informational; staff explicitly records exam status.
                            'exam_status' => $latest === null ? 'not_assessed' : $this->displayStatus($latest),
                            'can_schedule' => $latest === null || in_array($latest->getRawOriginal('result_status'), ['failed', 'incomplete'], true),
                            'latest_exam' => $latest?->toArray(),
                            'attempts' => $stage->examRecords->sortBy('attempt_number')->values(),
                        ];
                    })->filter(function (array $stage) use ($enrollment, $category): bool {
                        if (! $category) return true;
                        $record = $enrollment->stageRecords->firstWhere('id', $stage['stage_record_id']);
                        return $record !== null && $this->examCategory($enrollment, $record) === $category;
                    })->values()->all(),
            ];
        });

        return $enrollments;
    }

    /** Return filtered exam totals across every matching enrollment, not only the current page. */
    public function summary(array $filters, ?User $user): array
    {
        // Keep all three cards visible when one category is selected.
        return $this->rosterStatistics($filters, $user)['summary'];
    }

    /** Share category rules between full-result counts and filtering before pagination. */
    private function rosterStatistics(array $filters, ?User $user): array
    {
        $enrollments = $this->rosterQuery($filters, $user)
            ->with([
                'student:id',
                'course:id,duration_months',
                'batch:id,starts_on',
                'stageRecords.courseStage',
                'stageRecords.examRecords' => fn ($query) => $query->orderByDesc('attempt_number'),
            ])
            ->get();

        $eligibleStudents = [];
        $retakeStudents = [];
        $passedStudents = [];
        $studentIds = [];
        $examStages = 0;
        $passedExams = 0;
        $matches = ['eligible' => [], 'retake' => [], 'passed' => []];

        foreach ($enrollments as $enrollment) {
            $studentIds[(int) $enrollment->student_id] = true;
            foreach ($enrollment->stageRecords as $stage) {
                if (! $stage->courseStage?->is_active || ! $stage->courseStage->requires_exam) {
                    continue;
                }

                $examStages++;
                $category = $this->examCategory($enrollment, $stage);
                if ($category !== null) $matches[$category][(int) $enrollment->id] = (int) $enrollment->id;
                if ($category === 'passed') {
                    $passedStudents[(int) $enrollment->student_id] = true;
                    $passedExams++;
                    continue;
                }

                if ($category === 'retake') {
                    $retakeStudents[(int) $enrollment->student_id] = true;
                } elseif ($category === 'eligible') {
                    $eligibleStudents[(int) $enrollment->student_id] = true;
                }
            }
        }

        return ['matches' => array_map('array_values', $matches), 'summary' => [
            'students' => count($studentIds),
            'exam_stages' => $examStages,
            'passed_exams' => $passedExams,
            'eligible_students' => count($eligibleStudents),
            'retake_students' => count($retakeStudents),
            'passed_students' => count($passedStudents),
        ]];
    }

    /** Manual decisions remain authoritative; unassessed stages can also qualify automatically. */
    private function examCategory(Enrollment $enrollment, StudentStageRecord $stage): ?string
    {
        $attempts = $stage->examRecords->sortBy('attempt_number')->values();
        $latest = $attempts->last();
        if ($latest === null) {
            $startsOn = $enrollment->getRawOriginal('starts_on') ?: $enrollment->batch?->getRawOriginal('starts_on');
            $durationComplete = $startsOn !== null && ! Carbon::parse($startsOn)->addMonthsNoOverflow((int) $enrollment->course->duration_months)->startOfDay()->isFuture();
            return $durationComplete && $this->academics->examEligibility($enrollment, $stage)['eligible'] ? 'eligible' : null;
        }
        $result = $latest->getRawOriginal('result_status');
        if ($result === 'passed') return 'passed';
        if (in_array($result, ['failed', 'incomplete'], true)) return 'retake';
        if ($result !== 'pending' || ! in_array($latest->getRawOriginal('attempt_status'), ['scheduled', 'appeared'], true)) return null;
        if ((int) $latest->attempt_number > 1 && $attempts->slice(0, -1)->contains(
            fn ($attempt): bool => in_array($attempt->getRawOriginal('result_status'), ['failed', 'incomplete'], true),
        )) return 'retake';
        return (int) $latest->attempt_number === 1 && $latest->getRawOriginal('attempt_status') === 'scheduled' ? 'eligible' : null;
    }

    /** Apply the same scoped filters to the roster page and its full-result summary. */
    private function rosterQuery(array $filters, ?User $user): Builder
    {
        return Enrollment::query()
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
            ->whereHas('course.stages', fn (Builder $query) => $query->where('is_active', true)->where('requires_exam', true))
            ->when(filled($filters['student_id'] ?? null), fn (Builder $query) => $query->where('student_id', (int) $filters['student_id']))
            ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                $term = trim((string) $filters['search']);
                $partialTerm = '%'.mb_strtolower($term).'%';

                // Staff search by public student code, name, numeric student ID, or enrollment code.
                $query->where(function (Builder $searchQuery) use ($term, $partialTerm): void {
                    $searchQuery->whereHas('student', function (Builder $studentQuery) use ($term, $partialTerm): void {
                        $studentQuery->whereRaw('LOWER(student_code) LIKE ?', [$partialTerm])
                            ->orWhereRaw('LOWER(full_name) LIKE ?', [$partialTerm])
                            ->orWhereRaw('phone LIKE ?', ['%'.$term.'%']);

                        if (ctype_digit($term)) {
                            $studentQuery->orWhereKey((int) $term);
                        }
                    })->orWhereRaw('LOWER(enrollments.enrollment_code) LIKE ?', [$partialTerm]);
                });
            });
    }

    private function displayStatus(ExamRecord $exam): string
    {
        if ($exam->getRawOriginal('attempt_status') === 'absent') {
            return 'absent';
        }
        if ($exam->getRawOriginal('result_status') !== 'pending') {
            return $exam->getRawOriginal('result_status');
        }
        if ($exam->getRawOriginal('attempt_status') === 'appeared') {
            return 'pending_result';
        }

        return 'eligible';
    }

}
