<?php

namespace App\Modules\Academy\Services\Enrollments;

use App\Enums\Academy\EnrollmentStatus;
use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Academy\Enrollment;
use App\Models\Academy\EnrollmentHistory;
use App\Models\Academy\Student;
use App\Models\Academy\StudentStageHistory;
use App\Models\Academy\StudentStageRecord;
use App\Models\Finance\StudentTuitionPayment;
use App\Models\Institute\Branch;
use App\Modules\Academy\Certificate\Services\CertificateEnrollmentService;
use App\Modules\Academy\Policies\EnrollmentIntegrityPolicy;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentEnrollmentService
{
    public function __construct(private readonly InstituteProfile $instituteProfile, private readonly EnrollmentIntegrityPolicy $integrity) {}

    private const ACTIVE_ENROLLMENT_STATUSES = [
        'enrolled',
        'ongoing',
        'on_hold',
    ];

    private const AVAILABLE_BATCH_STATUSES = [
        'active',
        'open',
        'upcoming',
        'ongoing',
    ];

    /** List institute enrollments; the page's branch filter controls which branch is shown. */
    public function directory(
        ?string $search = null,
        ?string $status = null,
        int $perPage = 15,
        ?int $branchId = null,
        ?string $enrollmentId = null,
    ): LengthAwarePaginator {
        $term = trim((string) $search);

        return Enrollment::withoutGlobalScope('assigned_branches')
            ->whereHas('course', fn ($query) => $query->where('institute_id', $this->instituteProfile->id() ?? 0))
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when(trim((string) $enrollmentId) !== '', fn ($query) => $query->where('enrollment_code', trim((string) $enrollmentId)))
            ->when($status !== null && $status !== '', fn ($query) => $query->where('status', $status))
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.mb_strtolower($term).'%';
                $query->where(function ($matches) use ($like): void {
                    $matches->whereRaw('LOWER(enrollment_code) LIKE ?', [$like])
                        ->orWhereHas('student', fn ($student) => $student->where(function ($studentMatches) use ($like): void {
                            $studentMatches->whereRaw('LOWER(student_code) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(full_name) LIKE ?', [$like])
                                ->orWhere('phone', 'LIKE', $like);
                        }))
                        ->orWhereHas('course', fn ($course) => $course->whereRaw('LOWER(name) LIKE ?', [$like]))
                        ->orWhereHas('batch', fn ($batch) => $batch->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            })
            ->with([
                'student:id,student_code,full_name,phone,admission_branch_id',
                'course:id,code,name,duration_months,completion_period_months,certificate_only',
                'course.stages:id,course_id,name,sequence_number,requires_exam,certificate_enabled,is_active',
                'batch:id,course_id,branch_id,code,name,starts_on',
                'branch:id,name',
                'stageRecords' => fn ($query) => $query
                    ->withoutGlobalScope('assigned_branches')
                    ->with([
                        'latestExam',
                        'certificates' => fn ($certificates) => $certificates->orderByDesc('id'),
                    ]),
            ])
            ->orderByDesc('enrollment_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->through(function (Enrollment $enrollment): Enrollment {
                $enrollment->setAttribute('can_delete', $this->canDelete($enrollment));
                $enrollment->setAttribute('academic_statuses', $this->academicStatuses($enrollment));

                return $enrollment;
            });
    }

    /** Summarize semester exam and certificate states for the enrollment workspace. */
    private function academicStatuses(Enrollment $enrollment): array
    {
        $records = $enrollment->stageRecords->keyBy('course_stage_id');

        return $enrollment->course->stages
            ->sortBy('sequence_number')
            ->map(function ($stage) use ($records): array {
                $record = $records->get($stage->id);
                $exam = $record?->latestExam;
                $examStatus = 'not_assessed';

                if ($exam !== null) {
                    $resultStatus = $exam->getRawOriginal('result_status');
                    $examStatus = $resultStatus !== 'pending'
                        ? $resultStatus
                        : match ($exam->getRawOriginal('attempt_status')) {
                            'absent' => 'absent',
                            'appeared' => 'pending_result',
                            default => 'eligible',
                        };
                }

                $certificate = $record?->certificates->first();

                return [
                    'course_stage_id' => (int) $stage->id,
                    'stage_record_id' => $record?->id,
                    'name' => $stage->name,
                    'sequence_number' => (int) $stage->sequence_number,
                    'requires_exam' => (bool) $stage->requires_exam,
                    'certificate_enabled' => (bool) $stage->certificate_enabled,
                    'exam_status' => $stage->requires_exam ? $examStatus : 'not_required',
                    'certificate_status' => ! $stage->certificate_enabled
                        ? 'not_required'
                        : ($certificate?->getRawOriginal('status') ?? 'not_issued'),
                    'certificate_id' => $certificate?->id,
                ];
            })
            ->values()
            ->all();
    }

    /** Return course IDs that the student cannot enroll in again within the validity window. */
    public function unavailableCourseIds(Student $student): array
    {
        return $this->integrity->unavailableCourseIds($student);
    }

    /** @param array{course_id: int, batch_id: int, enrollment_date: string, tuition_waiver_amount?: string, tuition_waiver_reason?: ?string} $data */
    public function enroll(Student $student, array $data): Enrollment
    {
        return DB::transaction(function () use ($student, $data): Enrollment {
            $lockedStudent = Student::query()
                ->lockForUpdate()
                ->whereKey($student->getKey())
                ->firstOrFail();
            $course = Course::query()
                ->lockForUpdate()
                ->whereKey($data['course_id'])
                ->firstOrFail();
            $this->assertAdmuBadgeEligibility($lockedStudent, $course);
            $batch = Batch::query()
                ->lockForUpdate()
                ->whereKey($data['batch_id'])
                ->firstOrFail();
            $branch = Branch::query()
                ->lockForUpdate()
                ->whereKey($batch->branch_id)
                ->first();

            if ((int) $lockedStudent->institute_id !== (int) ($this->instituteProfile->id() ?? 0)) {
                throw ValidationException::withMessages([
                    'student' => 'The student does not belong to the configured institute.',
                ]);
            }

            if (! in_array($lockedStudent->getRawOriginal('status'), ['registered', 'active'], true)) {
                throw ValidationException::withMessages([
                    'student' => 'The student is not eligible for enrollment.',
                ]);
            }

            if ($course->getRawOriginal('status') !== 'active'
                || ! $course->is_available_for_enrollment
                || ! $course->is_active) {
                throw ValidationException::withMessages([
                    'course_id' => 'The selected course is not available for enrollment.',
                ]);
            }

            if ((int) $course->institute_id !== (int) $lockedStudent->institute_id) {
                throw ValidationException::withMessages([
                    'course_id' => "The course must belong to the student's institute.",
                ]);
            }

            if ((int) $batch->course_id !== (int) $course->id) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The batch must belong to the selected course.',
                ]);
            }

            if (! $branch || ! $branch->is_active
                || (int) $branch->institute_id !== (int) $course->institute_id) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The batch branch must belong to the selected course institute.',
                ]);
            }

            $this->integrity->assertActorBranch((int) $branch->id);
            if ((int) $lockedStudent->admission_branch_id !== (int) $branch->id) {
                throw ValidationException::withMessages(['batch_id' => 'Enroll the student at their admission branch.']);
            }

            if (Schema::hasTable('course_branch') && ! $course->branches()->whereKey($branch->id)->exists()) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The selected course is not offered at this branch.',
                ]);
            }

            if (! in_array(strtolower(trim((string) $batch->status)), self::AVAILABLE_BATCH_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The selected batch is not open for enrollment.',
                ]);
            }

            $enrollmentDate = Carbon::parse($data['enrollment_date']);
            if ($lockedStudent->admission_date !== null && $enrollmentDate->lt(Carbon::parse($lockedStudent->getRawOriginal('admission_date'))->startOfDay())) {
                throw ValidationException::withMessages(['enrollment_date' => 'Enrollment cannot precede the student admission date.']);
            }
            $opensOn = $batch->getRawOriginal('admission_opens_on');
            $closesOn = $batch->getRawOriginal('admission_closes_on');

            if ($opensOn !== null && $enrollmentDate->lt(Carbon::parse((string) $opensOn)->startOfDay())) {
                throw ValidationException::withMessages([
                    'enrollment_date' => 'Enrollment cannot occur before the batch admission period opens.',
                ]);
            }

            if ($closesOn !== null && $enrollmentDate->gt(Carbon::parse((string) $closesOn)->endOfDay())) {
                throw ValidationException::withMessages([
                    'enrollment_date' => 'Enrollment cannot occur after the batch admission period closes.',
                ]);
            }

            $this->integrity->assertCourseAvailable($lockedStudent, (int) $course->id);

            if ($batch->capacity !== null) {
                $activeEnrollmentCount = Enrollment::query()
                    ->where('batch_id', $batch->id)
                    ->whereIn('status', EnrollmentIntegrityPolicy::SEAT_STATUSES)
                    ->count();

                if ($activeEnrollmentCount >= $batch->capacity) {
                    throw ValidationException::withMessages([
                        'batch_id' => 'The selected batch has reached its enrollment capacity.',
                    ]);
                }
            }

            $startsOn = Carbon::parse($batch->getRawOriginal('starts_on'));
            $expectedCompletion = $startsOn->copy()->addMonths($course->duration_months);
            $completionDeadline = $startsOn->copy()->addMonths($course->completion_period_months);
            $priceVersion = $this->applicableCoursePrice($course, (int) $batch->branch_id, $enrollmentDate);

            // Every enrollment needs a fixed fee balance so its own initial payment can be verified.
            if ($priceVersion === null) {
                throw ValidationException::withMessages([
                    'course_id' => 'An approved course fee is required before enrollment can be created.',
                ]);
            }

            $waiverAmount = number_format((float) ($data['tuition_waiver_amount'] ?? 0), 2, '.', '');
            $waiverCents = $this->moneyToCents($waiverAmount);

            if ($waiverCents < 0 || $this->moneyToCents((string) $priceVersion->amount) <= $waiverCents) {
                throw ValidationException::withMessages([
                    'tuition_waiver_amount' => 'The adjustment must be non-negative and leave a positive agreed course fee for the initial payment.',
                ]);
            }

            if ($waiverCents > 0) {
                if (auth()->id() === null) {
                    throw ValidationException::withMessages([
                        'tuition_waiver_amount' => 'A signed-in user is required to approve a fee adjustment.',
                    ]);
                }
            }

            $enrollmentData = [
                // API enrollment creation supplies the staff-entered code; internal
                // service callers retain a generated fallback for legacy workflows.
                'enrollment_code' => trim((string) ($data['enrollment_code'] ?? ('ENR-'.Str::upper((string) Str::uuid())))),
                'student_id' => $lockedStudent->id,
                'course_id' => $course->id,
                'branch_id' => $batch->branch_id,
                'batch_id' => $batch->id,
                'enrollment_date' => $enrollmentDate,
                'starts_on' => $startsOn,
                'expected_completion_on' => $expectedCompletion,
                'completion_deadline_on' => $completionDeadline,
                'status' => 'pending_payment',
                'is_active' => false,
            ];

            // Snapshot the approved branch or default price so later price changes do not alter this enrollment.
            if ($priceVersion !== null) {
                $enrollmentData += [
                    'course_price_version_id' => $priceVersion->id,
                    'tuition_original_amount' => $priceVersion->amount,
                    'tuition_waiver_amount' => $waiverAmount,
                    'tuition_waiver_reason' => $waiverCents > 0 && filled($data['tuition_waiver_reason'] ?? null)
                        ? trim((string) $data['tuition_waiver_reason'])
                        : null,
                    'tuition_waiver_approved_by' => $waiverCents > 0 ? auth()->id() : null,
                    'tuition_waiver_approved_at' => $waiverCents > 0 ? now() : null,
                    'tuition_issued_on' => $enrollmentDate->toDateString(),
                    'tuition_status' => 'unpaid',
                ];
            }

            $enrollment = Enrollment::query()->create($enrollmentData);

            $this->recordEnrollmentHistory($enrollment, 'created', null, [
                'course_id' => $course->id,
                'batch_id' => $batch->id,
                'status' => 'pending_payment',
            ]);

            return $enrollment;
        });
    }

    /** Assign a no-fee, no-batch certificate course while preserving standard enrollment identity and scope checks. */
    public function enrollCertificateOnly(Student $student, array $data): Enrollment
    {
        return DB::transaction(function () use ($student, $data): Enrollment {
            $lockedStudent = Student::query()->lockForUpdate()->whereKey($student->getKey())->firstOrFail();
            $course = Course::query()->lockForUpdate()->whereKey((int) $data['course_id'])->firstOrFail();
            $this->integrity->assertStudentEligible($lockedStudent);

            if ((int) $lockedStudent->institute_id !== (int) ($this->instituteProfile->id() ?? 0)
                || (int) $course->institute_id !== (int) $lockedStudent->institute_id) {
                throw ValidationException::withMessages(['course_id' => 'Choose a certificate-only course from the configured institute.']);
            }
            if (! $course->certificate_only || ! $course->is_active
                || $course->getRawOriginal('status') !== 'active' || ! $course->is_available_for_enrollment) {
                throw ValidationException::withMessages(['course_id' => 'Choose an active certificate-only course available for enrollment.']);
            }
            $this->assertAdmuBadgeEligibility($lockedStudent, $course);

            $branch = $lockedStudent->admissionBranch()->first();
            if ($branch === null || ! $branch->is_active || (int) $branch->institute_id !== (int) $lockedStudent->institute_id) {
                throw ValidationException::withMessages(['student' => 'Set an active admission branch for the student before assigning this course.']);
            }
            $this->integrity->assertActorBranch((int) $branch->id);
            if (Schema::hasTable('course_branch') && ! $course->branches()->whereKey($branch->id)->exists()) {
                throw ValidationException::withMessages(['course_id' => 'This certificate-only course is not assigned to the student’s admission branch.']);
            }
            if (! $course->certificateTemplates()->where('category', 'academic')->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['course_id' => 'Add an active Academic or Main certificate template before assigning this course.']);
            }

            $stages = $course->stages()->where('is_active', true)->orderBy('sequence_number')->get();
            if ($stages->count() !== 1 || ! $stages[0]->requires_exam || ! $stages[0]->certificate_enabled || (int) $stages[0]->duration_months !== 0 || $stages[0]->subjects()->exists()) {
                throw ValidationException::withMessages(['course_id' => 'The certificate-only course must have one active exam and certificate stage with no modules.']);
            }

            $this->integrity->assertCourseAvailable($lockedStudent, (int) $course->id);
            $enrollmentDate = Carbon::parse((string) $data['enrollment_date']);
            if ($lockedStudent->admission_date !== null
                && $enrollmentDate->lt(Carbon::parse($lockedStudent->getRawOriginal('admission_date'))->startOfDay())) {
                throw ValidationException::withMessages(['enrollment_date' => 'Enrollment cannot precede the student admission date.']);
            }

            $enrollment = Enrollment::query()->create([
                'enrollment_code' => trim((string) $data['enrollment_code']),
                'student_id' => $lockedStudent->id,
                'course_id' => $course->id,
                'branch_id' => $branch->id,
                'batch_id' => null,
                'enrollment_date' => $enrollmentDate,
                'starts_on' => $enrollmentDate,
                'expected_completion_on' => $enrollmentDate,
                'completion_deadline_on' => $enrollmentDate,
                'status' => 'ongoing',
                'is_active' => true,
                'notes' => 'Certificate-only course enrollment; no batch or tuition applies.',
            ]);

            $this->recordEnrollmentHistory($enrollment, 'created', null, [
                'course_id' => $course->id,
                'branch_id' => $branch->id,
                'batch_id' => null,
                'status' => 'ongoing',
                'certificate_only' => true,
                'tuition_required' => false,
            ]);
            $this->createInitialStageRecords($enrollment, $course, null, $enrollmentDate);

            return $enrollment->refresh();
        });
    }

    public function transferBatch(Enrollment $enrollment, Batch $newBatch, ?string $reason = null): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $newBatch, $reason): Enrollment {
            $student = Student::query()->whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            $lockedEnrollment = Enrollment::query()
                ->whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($lockedEnrollment->course()->value('certificate_only')) {
                throw ValidationException::withMessages(['enrollment' => 'Certificate-only enrollments do not use batch transfers.']);
            }
            $lockedBatch = Batch::query()
                ->whereKey($newBatch->id)
                ->lockForUpdate()
                ->firstOrFail();
            $course = Course::query()->findOrFail($lockedEnrollment->course_id);
            $this->assertAdmuBadgeEligibility($student, $course);
            $branch = Branch::query()->find($lockedBatch->branch_id);
            $this->integrity->assertActorBranch((int) $lockedEnrollment->branch_id);
            $this->integrity->assertActorBranch((int) $lockedBatch->branch_id);
            $this->integrity->assertStudentEligible($student);

            if (! in_array($lockedEnrollment->getRawOriginal('status'), self::ACTIVE_ENROLLMENT_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Only active enrollments can be transferred.',
                ]);
            }

            if ((int) $lockedBatch->course_id !== (int) $lockedEnrollment->course_id
                || ! $branch
                || ! $branch->is_active
                || (int) $branch->institute_id !== (int) $course->institute_id) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The destination batch must belong to the same course and institute.',
                ]);
            }
            if (Schema::hasTable('course_branch') && ! $course->branches()->whereKey($branch->id)->exists()) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The course is no longer offered at the destination branch.',
                ]);
            }

            if (! in_array(strtolower(trim((string) $lockedBatch->status)), self::AVAILABLE_BATCH_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The destination batch is not eligible for transfers.',
                ]);
            }

            if ($lockedBatch->capacity !== null) {
                $capacityUsed = Enrollment::query()
                    ->where('batch_id', $lockedBatch->id)
                    ->whereIn('status', EnrollmentIntegrityPolicy::SEAT_STATUSES)
                    ->whereKeyNot($lockedEnrollment->id)
                    ->count();

                if ($capacityUsed >= $lockedBatch->capacity) {
                    throw ValidationException::withMessages([
                        'batch_id' => 'The destination batch has reached its enrollment capacity.',
                    ]);
                }
            }

            $oldValues = [
                'batch_id' => $lockedEnrollment->batch_id,
                'branch_id' => $lockedEnrollment->branch_id,
            ];
            $newValues = [
                'batch_id' => $lockedBatch->id,
                'branch_id' => $lockedBatch->branch_id,
            ];

            if ($oldValues === $newValues) {
                return $lockedEnrollment;
            }

            $lockedEnrollment->update($newValues);
            $lockedEnrollment->stageRecords()
                ->whereIn('status', ['pending', 'ongoing', 'on_hold', 'incomplete'])
                ->get()
                ->each(function (StudentStageRecord $record) use ($lockedBatch): void {
                    $oldBatchId = $record->batch_id;
                    $record->update(['batch_id' => $lockedBatch->id]);
                    StudentStageHistory::query()->create([
                        'enrollment_id' => $record->enrollment_id,
                        'student_stage_record_id' => $record->id,
                        'event_type' => 'batch_transferred',
                        'old_values' => ['batch_id' => $oldBatchId],
                        'new_values' => ['batch_id' => $lockedBatch->id],
                    ]);
                });
            $this->recordEnrollmentHistory($lockedEnrollment, 'batch_transferred', $oldValues, $newValues, $reason);

            return $lockedEnrollment->refresh();
        });
    }

    public function updateAssignment(
        Enrollment $enrollment,
        Course $newCourse,
        Batch $newBatch,
        ?string $enrollmentDate = null,
        ?string $reason = null,
        ?string $enrollmentCode = null,
    ): Enrollment {
        return DB::transaction(function () use ($enrollment, $newCourse, $newBatch, $enrollmentDate, $reason, $enrollmentCode): Enrollment {
            // All enrollment writers acquire the student lock before enrollment/batch locks.
            $student = Student::query()->whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            $lockedEnrollment = Enrollment::query()
                ->whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($lockedEnrollment->course()->value('certificate_only') || $newCourse->certificate_only) {
                throw ValidationException::withMessages(['enrollment' => 'Certificate-only enrollments cannot be reassigned to a batch or another course.']);
            }
            $course = Course::query()->whereKey($newCourse->id)->lockForUpdate()->firstOrFail();
            $this->assertAdmuBadgeEligibility($student, $course);
            $batch = Batch::query()->whereKey($newBatch->id)->lockForUpdate()->firstOrFail();
            $branch = Branch::query()->find($batch->branch_id);
            $this->integrity->assertActorBranch((int) $lockedEnrollment->branch_id);
            $this->integrity->assertActorBranch((int) $batch->branch_id);
            $this->integrity->assertStudentEligible($student);

            if (! in_array($lockedEnrollment->getRawOriginal('status'), EnrollmentIntegrityPolicy::SEAT_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Only current enrollments can have their course or batch assignment changed.',
                ]);
            }

            if ($course->getRawOriginal('status') !== 'active'
                || ! $course->is_active
                || ! $course->is_available_for_enrollment
                || (int) $course->institute_id !== (int) $student->institute_id) {
                throw ValidationException::withMessages([
                    'course_id' => 'The selected course is not available to this student.',
                ]);
            }

            if ((int) $batch->course_id !== (int) $course->id
                || ! $branch
                || ! $branch->is_active
                || (int) $branch->institute_id !== (int) $course->institute_id
                || ! in_array(strtolower(trim((string) $batch->status)), self::AVAILABLE_BATCH_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The selected batch is not eligible for this course assignment.',
                ]);
            }
            if (Schema::hasTable('course_branch') && ! $course->branches()->whereKey($branch->id)->exists()) {
                throw ValidationException::withMessages([
                    'batch_id' => 'The course is not offered at the selected branch.',
                ]);
            }

            $this->integrity->assertCourseAvailable($student, (int) $course->id, (int) $lockedEnrollment->id);

            if ($batch->capacity !== null) {
                $capacityUsed = Enrollment::query()
                    ->where('batch_id', $batch->id)
                    ->whereIn('status', EnrollmentIntegrityPolicy::SEAT_STATUSES)
                    ->where('id', '!=', $lockedEnrollment->id)
                    ->count();
                if ($capacityUsed >= $batch->capacity) {
                    throw ValidationException::withMessages([
                        'batch_id' => 'The selected batch has reached its enrollment capacity.',
                    ]);
                }
            }

            $courseChanged = (int) $lockedEnrollment->course_id !== (int) $course->id;
            if ($courseChanged && (
                $lockedEnrollment->stageRecords()->exists()
                || $lockedEnrollment->certificates()->exists()
                || $lockedEnrollment->hasTuition()
                || $lockedEnrollment->tuitionPayments()->exists()
                || $lockedEnrollment->expenses()->exists()
            )) {
                throw ValidationException::withMessages([
                    'course_id' => 'Course assignment cannot change after academic, certificate, or financial records exist.',
                ]);
            }

            $oldValues = [
                'enrollment_code' => $lockedEnrollment->enrollment_code,
                'course_id' => $lockedEnrollment->course_id,
                'batch_id' => $lockedEnrollment->batch_id,
                'branch_id' => $lockedEnrollment->branch_id,
                'starts_on' => $lockedEnrollment->getRawOriginal('starts_on'),
                'enrollment_date' => $lockedEnrollment->getRawOriginal('enrollment_date'),
                'expected_completion_on' => $lockedEnrollment->getRawOriginal('expected_completion_on'),
                'completion_deadline_on' => $lockedEnrollment->getRawOriginal('completion_deadline_on'),
            ];
            $startsOn = Carbon::parse($batch->getRawOriginal('starts_on'));
            $newValues = [
                'enrollment_code' => trim($enrollmentCode ?? $lockedEnrollment->enrollment_code),
                'course_id' => $course->id,
                'batch_id' => $batch->id,
                'branch_id' => $batch->branch_id,
                'starts_on' => $startsOn->toDateString(),
                'expected_completion_on' => $startsOn->copy()->addMonths($course->duration_months)->toDateString(),
                'completion_deadline_on' => $startsOn->copy()->addMonths($course->completion_period_months)->toDateString(),
                'enrollment_date' => $enrollmentDate ?? $lockedEnrollment->getRawOriginal('enrollment_date'),
            ];

            if ($oldValues === array_intersect_key($newValues, $oldValues)) {
                return $lockedEnrollment;
            }

            $codeTaken = Enrollment::withoutGlobalScope('assigned_branches')
                ->where('enrollment_code', $newValues['enrollment_code'])
                ->whereKeyNot($lockedEnrollment->id)
                ->exists();
            if ($codeTaken) {
                throw ValidationException::withMessages([
                    'enrollment_code' => 'This enrollment ID is already in use.',
                ]);
            }

            $lockedEnrollment->update($newValues);
            if ($courseChanged) {
                $this->createInitialStageRecords($lockedEnrollment, $course, $batch, $startsOn);
            } else {
                $lockedEnrollment->stageRecords()
                    ->whereIn('status', ['pending', 'ongoing', 'on_hold', 'incomplete'])
                    ->get()
                    ->each(function (StudentStageRecord $record) use ($batch, $reason): void {
                        $oldBatchId = $record->batch_id;
                        $record->update(['batch_id' => $batch->id]);
                        StudentStageHistory::query()->create([
                            'enrollment_id' => $record->enrollment_id,
                            'student_stage_record_id' => $record->id,
                            'actor_user_id' => auth()->id(),
                            'event_type' => 'batch_transferred',
                            'old_values' => ['batch_id' => $oldBatchId],
                            'new_values' => ['batch_id' => $batch->id],
                            'reason' => $reason,
                        ]);
                    });
            }

            $this->recordEnrollmentHistory($lockedEnrollment, 'assignment_changed', $oldValues, $newValues, $reason);

            return $lockedEnrollment->refresh();
        });
    }

    /** Delete an enrollment only when no tuition payment record is linked to it. */
    public function delete(Enrollment $enrollment): void
    {
        DB::transaction(function () use ($enrollment): void {
            Student::query()->whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            $lockedEnrollment = Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $this->integrity->assertActorBranch((int) $lockedEnrollment->branch_id);

            if ($lockedEnrollment->course()->value('certificate_only')
                && $lockedEnrollment->stageRecords()->where(function ($query): void {
                    $query->whereHas('examRecords')->orWhereHas('certificates');
                })->exists()) {
                throw ValidationException::withMessages(['enrollment' => 'A certificate-only enrollment with exam or certificate history cannot be deleted.']);
            }

            if (! $this->canDelete($lockedEnrollment)) {
                abort(409, 'An enrollment with tuition payment records cannot be deleted.');
            }

            // Remove enrollment-owned history and dependent rows atomically before deleting the enrollment.
            EnrollmentHistory::query()->where('enrollment_id', $lockedEnrollment->id)->delete();
            $stageIds = $lockedEnrollment->stageRecords()->pluck('id');
            if ($stageIds->isNotEmpty()) {
                DB::table('exam_records')->whereIn('student_stage_record_id', $stageIds)->delete();
                DB::table('student_stage_histories')->whereIn('student_stage_record_id', $stageIds)->delete();
                app(CertificateEnrollmentService::class)->deleteStageCertificates($stageIds->all());
                DB::table('student_stage_records')->whereIn('id', $stageIds)->delete();
            }
            app(CertificateEnrollmentService::class)->deleteEnrollmentCertificates($lockedEnrollment);
            DB::table('student_stage_histories')->where('enrollment_id', $lockedEnrollment->id)->delete();
            DB::table('student_academic_exceptions')->where('enrollment_id', $lockedEnrollment->id)->delete();
            $expenseIds = DB::table('student_expenses')->where('enrollment_id', $lockedEnrollment->id)->pluck('id');
            if ($expenseIds->isNotEmpty()) {
                DB::table('student_expense_payments')->whereIn('student_expense_id', $expenseIds)->delete();
            }
            DB::table('student_expenses')->where('enrollment_id', $lockedEnrollment->id)->delete();
            DB::table('student_academic_exceptions')->where('enrollment_id', $lockedEnrollment->id)->delete();
            DB::table('student_communications')->where('enrollment_id', $lockedEnrollment->id)->delete();
            DB::table('student_notifications')->where('enrollment_id', $lockedEnrollment->id)->delete();
            DB::table('enrollments')->where('readmitted_from_enrollment_id', $lockedEnrollment->id)->update(['readmitted_from_enrollment_id' => $lockedEnrollment->id]);
            if (Schema::hasTable('student_tuitions')) {
                DB::table('student_tuitions')->where('enrollment_id', $lockedEnrollment->id)->delete();
            }
            $lockedEnrollment->delete();
        });
    }

    private function canDelete(Enrollment $enrollment): bool
    {
        return ! $enrollment->tuitionPayments()->exists();
    }

    private function assertAdmuBadgeEligibility(Student $student, Course $course): void
    {
        $normalizedCourseCode = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $course->code))) ?? '';
        if (str_starts_with($normalizedCourseCode, 'ADMU') && ! $student->is_admu) {
            throw ValidationException::withMessages([
                'student' => 'This ADMU course can only be assigned to a student with the ADMU badge.',
            ]);
        }
    }

    public function updateStatus(Enrollment $enrollment, string $status, ?string $reason = null): Enrollment
    {
        if (! in_array($status, array_column(EnrollmentStatus::cases(), 'value'), true)) {
            throw ValidationException::withMessages([
                'status' => 'The selected enrollment status is invalid.',
            ]);
        }

        return DB::transaction(function () use ($enrollment, $status, $reason): Enrollment {
            $student = Student::query()->whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            $lockedEnrollment = Enrollment::query()
                ->whereKey($enrollment->id)
                ->lockForUpdate()
                ->firstOrFail();
            $oldStatus = $lockedEnrollment->getRawOriginal('status');
            $this->integrity->assertActorBranch((int) $lockedEnrollment->branch_id);
            if ($lockedEnrollment->course()->value('certificate_only')) {
                throw ValidationException::withMessages(['status' => 'Certificate-only enrollment status is managed by its exam and certificate stage.']);
            }

            if ($oldStatus === $status) {
                return $lockedEnrollment;
            }
            if ($oldStatus === 'completed' || $status === 'pending_payment') {
                throw ValidationException::withMessages(['status' => 'Completed enrollments cannot be reopened, and existing enrollments cannot be reset to pending payment.']);
            }
            if ($oldStatus === 'pending_payment' && in_array($status, ['ongoing', 'on_hold', 'completed'], true)) {
                throw ValidationException::withMessages(['status' => 'Confirm the initial payment and activate the enrollment before changing academic status.']);
            }

            if (in_array($status, self::ACTIVE_ENROLLMENT_STATUSES, true)) {
                $this->integrity->assertStudentEligible($student);
                $this->integrity->assertCourseAvailable($student, (int) $lockedEnrollment->course_id, (int) $lockedEnrollment->id);
                $batch = Batch::query()->whereKey($lockedEnrollment->batch_id)->lockForUpdate()->first();
                if ($batch === null || (int) $batch->course_id !== (int) $lockedEnrollment->course_id
                    || (int) $batch->branch_id !== (int) $lockedEnrollment->branch_id
                    || ! in_array($batch->status, self::AVAILABLE_BATCH_STATUSES, true)) {
                    throw ValidationException::withMessages(['batch_id' => 'An available batch matching this enrollment course and branch is required.']);
                }
                if (! in_array($oldStatus, self::ACTIVE_ENROLLMENT_STATUSES, true)) {
                    $course = Course::query()->findOrFail($lockedEnrollment->course_id);
                    $this->assertAdmuBadgeEligibility($student, $course);
                    $branch = Branch::query()->find($lockedEnrollment->branch_id);
                    if (! $branch?->is_active || (int) $branch->institute_id !== (int) $student->institute_id
                        || (int) $course->institute_id !== (int) $student->institute_id
                        || ! $course->is_active || ! $course->is_available_for_enrollment || $course->getRawOriginal('status') !== 'active') {
                        throw ValidationException::withMessages(['course_id' => 'The course and branch must be available before activating this enrollment.']);
                    }
                }
                if ($batch->capacity !== null && $batch->currentlyEnrolledStudents()->whereKeyNot($lockedEnrollment->id)->count() >= $batch->capacity) {
                    throw ValidationException::withMessages(['batch_id' => 'The batch has reached its enrollment capacity.']);
                }
            }

            // Payment confirmation is the gate between a reserved enrollment and active study.
            if (in_array($status, self::ACTIVE_ENROLLMENT_STATUSES, true)
                && ! $this->hasConfirmedInitialPayment($lockedEnrollment)) {
                throw ValidationException::withMessages([
                    'status' => 'A confirmed initial tuition payment is required before enrollment can become active.',
                ]);
            }

            $updates = [
                'status' => $status,
                'is_active' => in_array($status, self::ACTIVE_ENROLLMENT_STATUSES, true),
            ];

            if ($status === 'completed') {
                if (! $this->hasCompletedMandatoryStages($lockedEnrollment)) {
                    throw ValidationException::withMessages([
                        'status' => 'The enrollment cannot be completed until all mandatory stages and recorded exams are passed.',
                    ]);
                }

                $updates['completed_on'] = now()->toDateString();
            }

            if ($status === 'enrolled' && $oldStatus === 'pending_payment') {
                $course = Course::query()->findOrFail($lockedEnrollment->course_id);
                $batch = Batch::query()->findOrFail($lockedEnrollment->batch_id);
                $startsOn = Carbon::parse($lockedEnrollment->getRawOriginal('starts_on'));
                // Academic participation records are created only after finance confirms the initial receipt.
                $this->createInitialStageRecords($lockedEnrollment, $course, $batch, $startsOn);
                app(CertificateEnrollmentService::class)->initialize($lockedEnrollment, $lockedEnrollment->student, $course);
            }

            $lockedEnrollment->update($updates);
            $this->recordEnrollmentHistory(
                $lockedEnrollment,
                'status_changed',
                ['status' => $oldStatus],
                ['status' => $status],
                $reason,
            );

            return $lockedEnrollment->refresh();
        });
    }

    /** Activate a reserved enrollment once Finance records enough confirmed tuition. */
    public function activateAfterConfirmedInitialPayment(Enrollment $enrollment): void
    {
        $freshEnrollment = Enrollment::query()->findOrFail($enrollment->id);

        if ($freshEnrollment->getRawOriginal('status') === 'pending_payment'
            && $this->hasConfirmedInitialPayment($freshEnrollment)) {
            $this->updateStatus($freshEnrollment, 'enrolled', 'Initial tuition payment confirmed.');
        }
    }

    /** Require at least one positive confirmed tuition receipt before activation. */
    private function hasConfirmedInitialPayment(Enrollment $enrollment): bool
    {
        // A positive deposit satisfies the initial-payment policy; the remaining tuition stays due.
        $confirmedAmount = StudentTuitionPayment::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('status', 'confirmed')
            ->sum('amount');

        return (float) $confirmedAmount > 0;
    }

    /** @return Collection<int, EnrollmentHistory> */
    public function history(Enrollment $enrollment): Collection
    {
        return $enrollment->history()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    private function createInitialStageRecords(Enrollment $enrollment, Course $course, ?Batch $batch, Carbon $startsOn): void
    {
        $stages = $course->stages()
            ->where('is_active', true)
            ->orderBy('sequence_number')
            ->get();
        $stageStart = $startsOn->copy();

        foreach ($stages as $index => $stage) {
            $stageEnd = $stageStart->copy()->addMonths((int) $stage->duration_months);
            $record = StudentStageRecord::query()->create([
                'enrollment_id' => $enrollment->id,
                'course_stage_id' => $stage->id,
                'batch_id' => $batch?->id,
                'started_on' => $index === 0 ? $stageStart->toDateString() : null,
                'expected_completion_on' => $stageEnd->toDateString(),
                'status' => $index === 0 ? 'ongoing' : 'pending',
            ]);

            StudentStageHistory::query()->create([
                'enrollment_id' => $enrollment->id,
                'student_stage_record_id' => $record->id,
                'event_type' => 'created',
                'new_values' => [
                    'course_stage_id' => $stage->id,
                    'status' => $record->getRawOriginal('status'),
                ],
            ]);

            $stageStart = $stageEnd;
        }
    }

    /** @param array<string, mixed>|null $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordEnrollmentHistory(
        Enrollment $enrollment,
        string $action,
        ?array $oldValues,
        ?array $newValues,
        ?string $reason = null,
    ): void {
        EnrollmentHistory::query()->create([
            'enrollment_id' => $enrollment->id,
            'actor_user_id' => auth()->id(),
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $reason,
        ]);
    }

    private function hasCompletedMandatoryStages(Enrollment $enrollment): bool
    {
        $mandatoryStages = Course::query()
            ->whereKey($enrollment->course_id)
            ->firstOrFail()
            ->stages()
            ->where('is_active', true)
            ->where('is_mandatory', true)
            ->get(['id', 'name', 'requires_exam']);

        if ($mandatoryStages->isEmpty()) {
            return true;
        }

        $stageRecords = $enrollment->stageRecords()
            ->whereIn('course_stage_id', $mandatoryStages->modelKeys())
            ->with('examRecords:id,student_stage_record_id,exam_name,attempt_number,result_status')
            ->get();

        if ($stageRecords->count() !== $mandatoryStages->count()) {
            return false;
        }

        foreach ($mandatoryStages as $stage) {
            $stageRecord = $stageRecords->firstWhere('course_stage_id', $stage->id);
            if (! $stageRecord) {
                return false;
            }

            if ($stageRecord->getRawOriginal('status') !== 'completed') {
                return false;
            }

            $latestExams = $stageRecord->examRecords
                ->groupBy('exam_name')
                ->map(fn ($attempts) => $attempts->sortByDesc('attempt_number')->first());
            if ($latestExams->contains(
                fn ($exam): bool => $exam->getRawOriginal('result_status') !== 'passed',
            )) {
                return false;
            }

            if ($stage->requires_exam && ! $latestExams->contains(
                fn ($exam): bool => $exam->getRawOriginal('result_status') === 'passed',
            )) {
                return false;
            }
        }

        return true;
    }

    /** Use a valid branch-specific approved price before the approved course default. */
    private function applicableCoursePrice(Course $course, int $branchId, Carbon $date): ?CoursePriceVersion
    {
        $effectivePriceQuery = static fn () => CoursePriceVersion::query()
            ->where('course_id', $course->id)
            ->where('status', 'approved')
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date->toDateString()))
            ->orderByDesc('effective_from')
            ->orderByDesc('version_number');

        return $effectivePriceQuery()->where('branch_id', $branchId)->first()
            ?? $effectivePriceQuery()->whereNull('branch_id')->first();
    }

    /** Convert a validated decimal amount into cents for exact comparisons. */
    private function moneyToCents(string $amount): int
    {
        $negative = str_starts_with($amount, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '-'), 2), 2, '');
        $cents = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

        return $negative ? -$cents : $cents;
    }
}
