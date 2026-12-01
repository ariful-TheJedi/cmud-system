<?php

namespace App\Modules\Academy\Services\ExamControl;

use App\Models\Academy\ExamRecord;
use App\Models\Academy\Enrollment;
use App\Models\Academy\CourseStage;
use App\Models\Academy\StudentStageHistory;
use App\Models\Academy\StudentStageRecord;
use App\Models\Security\User;
use App\Modules\Academy\Services\AcademicProgress\AcademicProgressService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Applies manual exam status decisions and preserves each attempt's audit history. */
class ExamStatusWorkflowService
{
    public function __construct(private readonly AcademicProgressService $academics)
    {
    }

    /** Create the enrollment's semester progress row on demand before recording a manual exam decision. */
    public function updateEnrollmentStageStatus(Enrollment $enrollment, CourseStage $courseStage, array $data): array
    {
        if ((int) $courseStage->course_id !== (int) $enrollment->course_id || ! $courseStage->requires_exam) {
            abort(404);
        }
        if ($enrollment->batch_id === null) {
            throw ValidationException::withMessages(['batch' => 'Assign this enrollment to a batch before recording its semester exam status.']);
        }

        $stage = $enrollment->stageRecords()->firstOrCreate(
            ['course_stage_id' => $courseStage->id],
            [
                'batch_id' => $enrollment->batch_id,
                'started_on' => $enrollment->getRawOriginal('starts_on') ?: $enrollment->batch?->getRawOriginal('starts_on'),
                'expected_completion_on' => $enrollment->getRawOriginal('expected_completion_on') ?: $enrollment->batch?->getRawOriginal('expected_ends_on'),
                'status' => 'pending',
            ],
        );

        return $this->updateStatus($enrollment, $stage, $data);
    }

    /** @param array<string, mixed> $data */
    public function updateStatus(Enrollment $enrollment, StudentStageRecord $stage, array $data): array
    {
        $status = (string) $data['status'];

        // Keep the existing branch scope on manual exam updates.
        $user = auth()->user();
        if ((int) $stage->enrollment_id !== (int) $enrollment->id) {
            abort(404);
        }
        $stage->loadMissing('courseStage:id,course_id,name,sequence_number');
        if ((int) $stage->courseStage->course_id !== (int) $enrollment->course_id) {
            abort(404);
        }

        $stage = StudentStageRecord::query()
            ->whereKey($stage->id)
            ->where('enrollment_id', $enrollment->id)
            ->when($user instanceof User && ! $user->is_super_admin, fn (Builder $query) =>
                $query->whereHas('enrollment', fn (Builder $enrollment) => $enrollment->where('branch_id', $user->branch_id ?? 0)))
            ->firstOrFail();
        $enrollment->loadMissing(['student:id,student_code,full_name', 'course:id,code,name', 'batch:id,code,name']);
        if ($user instanceof User && ! $user->is_super_admin && (int) $user->branch_id !== (int) $enrollment->branch_id) {
            abort(404);
        }

        $eligibility = $this->academics->examEligibility($enrollment, $stage);

        return DB::transaction(function () use ($enrollment, $stage, $status, $data, $eligibility): array {
            $lockedStage = StudentStageRecord::query()->whereKey($stage->id)->with('courseStage')->lockForUpdate()->firstOrFail();
            $latestExam = $lockedStage->examRecords()->orderByDesc('attempt_number')->lockForUpdate()->first();
            $this->assertForwardTransition($latestExam, $status);

            $oldStatus = $latestExam === null ? null : $this->displayStatus($latestExam, $eligibility['eligible']);
            $startsNewAttempt = $latestExam === null || $status === 'retake';
            $attemptStatus = match ($status) {
                'eligible', 'retake' => 'scheduled',
                'absent' => 'absent',
                default => 'appeared',
            };
            $resultStatus = in_array($status, ['passed', 'failed', 'incomplete'], true) ? $status : 'pending';
            $examFields = [
                'attempt_status' => $attemptStatus,
                'exam_name' => $data['exam_name'] ?? $latestExam?->exam_name ?? 'Manual status update',
                'exam_date' => $data['exam_date'] ?? $latestExam?->getRawOriginal('exam_date') ?? now()->toDateString(),
                'total_marks' => $data['total_marks'] ?? $latestExam?->getRawOriginal('total_marks'),
                'obtained_marks' => $data['obtained_marks'] ?? $latestExam?->getRawOriginal('obtained_marks'),
                'grade' => $data['grade'] ?? $latestExam?->grade,
                'result_status' => $resultStatus,
                'result_published_on' => in_array($status, ['passed', 'failed', 'incomplete'], true) ? now()->toDateString() : null,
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

            // Store the responsible user and before/after values for later audit review.
            StudentStageHistory::query()->create([
                'enrollment_id' => $lockedStage->enrollment_id,
                'student_stage_record_id' => $lockedStage->id,
                'actor_user_id' => auth()->id(),
                'event_type' => 'exam_control_status_changed',
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => $status, 'exam_record_id' => $attempt->id],
                'reason' => $data['remarks'] ?? null,
            ]);

            return [
                'status' => $status,
                'enrollment' => [
                    'id' => (int) $enrollment->id,
                    'enrollment_code' => $enrollment->enrollment_code,
                    'student' => ['id' => (int) $enrollment->student_id, 'student_code' => $enrollment->student->student_code, 'name' => $enrollment->student->full_name],
                    'course' => ['id' => (int) $enrollment->course_id, 'code' => $enrollment->course->code, 'name' => $enrollment->course->name],
                    'batch' => $enrollment->batch ? ['id' => (int) $enrollment->batch->id, 'code' => $enrollment->batch->code, 'name' => $enrollment->batch->name] : null,
                ],
                'semester' => [
                    'stage_record_id' => (int) $lockedStage->id,
                    'course_stage_id' => (int) $lockedStage->course_stage_id,
                    'name' => $lockedStage->courseStage->name,
                    'sequence_number' => (int) $lockedStage->courseStage->sequence_number,
                ],
                'exam' => $attempt->fresh(),
                'eligibility' => $eligibility,
            ];
        });
    }

    /** Disallow moving a completed attempt backward or restarting a failed attempt as eligible. */
    private function assertForwardTransition(?ExamRecord $latestExam, string $status): void
    {
        if ($latestExam === null) {
            if ($status === 'retake') {
                throw ValidationException::withMessages(['status' => 'A retake can only be scheduled after an unsuccessful attempt.']);
            }

            return;
        }

        $result = $latestExam->getRawOriginal('result_status');
        if ($result === 'passed') {
            throw ValidationException::withMessages(['status' => 'A passed exam attempt is final and cannot be changed.']);
        }

        if (in_array($result, ['failed', 'incomplete'], true)) {
            if ($status !== 'retake') {
                throw ValidationException::withMessages(['status' => 'This attempt is unsuccessful. Schedule a retake to create the next attempt.']);
            }

            return;
        }

        if ($status === 'retake') {
            throw ValidationException::withMessages(['status' => 'A retake can only be scheduled after an unsuccessful attempt.']);
        }

        // A scheduled retake is already attempt 2+; it must not be relabeled as an initial eligibility.
        if ($status === 'eligible' && (int) $latestExam->attempt_number > 1) {
            throw ValidationException::withMessages(['status' => 'This is already a retake attempt and cannot be changed back to eligible.']);
        }
    }

    private function displayStatus(ExamRecord $exam, bool $eligible): string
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

        return $eligible ? 'eligible' : 'not_eligible';
    }
}
