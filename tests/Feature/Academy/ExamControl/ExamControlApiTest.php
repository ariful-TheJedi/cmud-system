<?php

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Academy\CourseStage;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Academy\StudentStageRecord;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\Permission;
use App\Models\Security\User;
use App\Modules\Academy\Services\Enrollments\StudentEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Build a small relational fixture for the exam-control route scenarios. */
function examControlWorkflowFixture(): array
{
    $suffix = Str::upper(Str::random(8));
    $institute = Institute::query()->create([
        'code' => 'EC-INSTITUTE-'.$suffix,
        'name' => 'Exam Control Institute',
        'phone' => '01700000501',
        'email' => 'exam-control-'.$suffix.'@example.test',
        'address' => 'Exam control test address',
        'is_active' => true,
    ]);
    $branch = Branch::query()->create([
        'institute_id' => $institute->id,
        'code' => 'EC-BRANCH-'.$suffix,
        'name' => 'Exam Control Branch',
        'phone' => '01700000502',
        'address' => 'Exam control branch address',
        'is_active' => true,
    ]);
    $course = Course::query()->create([
        'institute_id' => $institute->id,
        'code' => 'EC-COURSE-'.$suffix,
        'name' => 'Exam Control Course',
        'duration_months' => 12,
        'completion_period_months' => 15,
        'is_active' => true,
    ]);
    // Enrollment validation requires the course to be offered at its selected branch.
    $course->branches()->attach($branch->id);
    CoursePriceVersion::query()->create([
        'course_id' => $course->id,
        'branch_id' => $branch->id,
        'version_number' => 1,
        'amount' => '10000.00',
        'effective_from' => '2025-01-01',
        'status' => 'approved',
    ]);
    $batch = Batch::query()->create([
        'course_id' => $course->id,
        'branch_id' => $branch->id,
        'code' => 'EC-BATCH-'.$suffix,
        'name' => 'Exam Control Batch',
        'starts_on' => now()->toDateString(),
        'expected_ends_on' => now()->addMonths(3)->toDateString(),
        'status' => 'open',
    ]);
    $student = Student::query()->create([
        'institute_id' => $institute->id,
        'admission_branch_id' => $branch->id,
        'student_code' => 'EC-STUDENT-'.$suffix,
        'admission_date' => now()->subYear()->toDateString(),
        'full_name' => 'Workflow Student',
        'phone' => '01700000503',
        'status' => 'active',
    ]);

    return compact('institute', 'branch', 'course', 'batch', 'student', 'suffix');
}

function examControlBranchUser(int $branchId): User
{
    $user = User::query()->create([
        'name' => 'Exam Control Staff',
        'email' => 'exam-staff-'.Str::lower(Str::random(8)).'@example.test',
        'password' => 'test-password',
        'is_active' => true,
        'is_super_admin' => false,
        'branch_id' => $branchId,
    ]);
    $user->branches()->sync([$branchId]);
    $permissionIds = collect(['academy.exams.view', 'academy.exams.update_status'])
        ->map(fn (string $name): int => (int) Permission::query()->firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
            ['label' => $name, 'description' => $name],
        )->id);
    $user->permissions()->sync($permissionIds);

    return $user;
}

/** Prepare an active academic fixture without coupling exam tests to billing behavior. */
function examControlStageRecord(Enrollment $enrollment, CourseStage $stage, Batch $batch): StudentStageRecord
{
    $enrollment->update(['status' => 'ongoing', 'is_active' => true]);

    return StudentStageRecord::query()->create([
        'enrollment_id' => $enrollment->id,
        'course_stage_id' => $stage->id,
        'batch_id' => $batch->id,
        'started_on' => $batch->getRawOriginal('starts_on'),
        'expected_completion_on' => $batch->getRawOriginal('expected_ends_on'),
        'status' => 'ongoing',
    ]);
}

/** Create card categories including automatic eligibility and multiple retake outcomes. */
function examControlCardFixture(): array
{
    $fixture = examControlWorkflowFixture();
    $fixture['course']->update(['duration_months' => 1]);
    $fixture['batch']->update(['starts_on' => now()->subMonths(2)->toDateString()]);
    $stage = CourseStage::query()->create([
        'course_id' => $fixture['course']->id, 'code' => 'CARDS-STAGE', 'name' => 'Card Assessment',
        'sequence_number' => 1, 'duration_months' => 1, 'is_active' => true, 'is_mandatory' => true, 'requires_exam' => true,
    ]);
    $enrollments = [];
    foreach (['automatic', 'scheduled', 'failed', 'retake', 'passed', 'awaiting_result', 'duration_pending'] as $index => $profile) {
        $student = $fixture['student']->replicate();
        $student->fill(['student_code' => 'CARD-STUDENT-'.$index, 'full_name' => 'Card Student '.$profile])->save();
        $enrollment = app(StudentEnrollmentService::class)->enroll($student, [
            'course_id' => $fixture['course']->id, 'batch_id' => $fixture['batch']->id, 'enrollment_date' => now()->toDateString(),
        ]);
        $record = examControlStageRecord($enrollment, $stage, $fixture['batch']);
        if ($profile === 'duration_pending') $enrollment->update(['starts_on' => now()->toDateString()]);
        $results = match ($profile) {
            'scheduled' => [['pending', 'scheduled']],
            'failed' => [['failed', 'appeared']],
            'retake' => [['failed', 'appeared'], ['pending', 'scheduled']],
            'passed' => [['failed', 'appeared'], ['passed', 'appeared']],
            'awaiting_result' => [['pending', 'appeared']],
            default => [],
        };
        foreach ($results as $attempt => [$result, $status]) {
            $record->examRecords()->create([
                'exam_name' => 'Card Examination', 'attempt_number' => $attempt + 1,
                'exam_date' => now()->toDateString(), 'attempt_status' => $status, 'result_status' => $result,
            ]);
        }
        $enrollments[$profile] = $enrollment;
    }
    return [...$fixture, 'stage' => $stage, 'enrollments' => $enrollments];
}

it('filters each summary card before pagination and preserves the other card totals', function (): void {
    $fixture = examControlCardFixture();
    $this->actingAs(examControlBranchUser($fixture['branch']->id));
    foreach (['eligible' => ['automatic', 'scheduled'], 'retake' => ['failed', 'retake'], 'passed' => ['passed']] as $category => $profiles) {
        $response = $this->getJson('/api/v1/exam-control/students?exam_status='.$category.'&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', count($profiles))
            ->assertJsonPath('summary.eligible_students', 2)->assertJsonPath('summary.retake_students', 2)
            ->assertJsonPath('summary.passed_students', 1)->assertJsonCount(1, 'data');
        $ids = [$response->json('data.0.enrollment_id')];
        if (count($profiles) > 1) {
            $page = $this->getJson('/api/v1/exam-control/students?exam_status='.$category.'&per_page=1&page=2')
                ->assertOk()->assertJsonPath('meta.total', count($profiles));
            $ids[] = $page->json('data.0.enrollment_id');
        }
        expect($ids)->toEqualCanonicalizing(array_map(fn ($profile) => $fixture['enrollments'][$profile]->id, $profiles));
    }
    $this->getJson('/api/v1/exam-control/students')->assertOk()->assertJsonPath('meta.total', 7);
    $this->getJson('/api/v1/exam-control/students?exam_status=unknown')->assertUnprocessable()->assertJsonValidationErrors('exam_status');
});

it('combines card filters with search course and batch filters without changing exam records', function (): void {
    $fixture = examControlCardFixture();
    $this->actingAs(examControlBranchUser($fixture['branch']->id));
    $before = \App\Models\Academy\ExamRecord::query()->count();
    $query = http_build_query(['exam_status' => 'retake', 'search' => 'Card Student retake', 'course_id' => $fixture['course']->id, 'batch_id' => $fixture['batch']->id]);
    $this->getJson('/api/v1/exam-control/students?'.$query)->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.enrollment_id', $fixture['enrollments']['retake']->id)->assertJsonPath('summary.retake_students', 1);
    $this->getJson('/api/v1/exam-control/students?exam_status=passed&search=missing-student')->assertOk()->assertJsonPath('meta.total', 0);
    expect(\App\Models\Academy\ExamRecord::query()->count())->toBe($before);
});

it('counts a student once per card and filters out other semester categories', function (): void {
    $fixture = examControlCardFixture();
    $otherStage = $fixture['stage']->replicate();
    $otherStage->fill(['code' => 'SECOND-CARD-STAGE', 'sequence_number' => 2])->save();
    $enrollment = $fixture['enrollments']['passed'];
    $record = examControlStageRecord($enrollment, $otherStage, $fixture['batch']);
    $record->examRecords()->create(['exam_name' => 'Second Exam', 'attempt_number' => 1, 'exam_date' => now()->toDateString(), 'attempt_status' => 'scheduled', 'result_status' => 'pending']);
    $this->actingAs(examControlBranchUser($fixture['branch']->id))
        ->getJson('/api/v1/exam-control/students?exam_status=passed')->assertOk()
        ->assertJsonPath('summary.passed_students', 1)->assertJsonPath('summary.eligible_students', 3)
        ->assertJsonPath('meta.total', 1)->assertJsonCount(1, 'data.0.stages')
        ->assertJsonPath('data.0.stages.0.stage.id', $fixture['stage']->id);
});

it('refreshes card membership when a retake passes', function (): void {
    $fixture = examControlCardFixture();
    $enrollment = $fixture['enrollments']['retake'];
    $this->actingAs(examControlBranchUser($fixture['branch']->id));
    $this->patchJson('/api/v1/exam-control/enrollments/'.$enrollment->id.'/stages/'.$fixture['stage']->id.'/status', [
        'status' => 'passed', 'total_marks' => 100, 'obtained_marks' => 85, 'grade' => 'A',
    ])->assertOk();
    $this->getJson('/api/v1/exam-control/students?exam_status=retake')->assertOk()
        ->assertJsonPath('meta.total', 1)->assertJsonPath('summary.retake_students', 1)->assertJsonPath('summary.passed_students', 2)
        ->assertJsonPath('data.0.enrollment_id', $fixture['enrollments']['failed']->id);
    $this->getJson('/api/v1/exam-control/students?exam_status=passed')->assertOk()->assertJsonPath('meta.total', 2);
});

it('keeps card counts and results branch scoped while allowing super administrators all branches', function (): void {
    $fixture = examControlCardFixture();
    $otherBranch = $fixture['branch']->replicate();
    $otherBranch->code = 'CARD-OTHER-BRANCH';
    $otherBranch->save();
    $fixture['course']->branches()->attach($otherBranch);
    $otherBatch = $fixture['batch']->replicate();
    $otherBatch->fill(['code' => 'CARD-OTHER-BATCH', 'branch_id' => $otherBranch->id])->save();
    $otherStudent = $fixture['student']->replicate();
    $otherStudent->fill(['student_code' => 'CARD-OTHER-STUDENT', 'admission_branch_id' => $otherBranch->id])->save();
    $otherEnrollment = $fixture['enrollments']['passed']->replicate();
    $otherEnrollment->fill(['enrollment_code' => 'CARD-OTHER-ENROLLMENT', 'student_id' => $otherStudent->id, 'branch_id' => $otherBranch->id, 'batch_id' => $otherBatch->id])->save();
    $stage = examControlStageRecord($otherEnrollment, $fixture['stage'], $otherBatch);
    $stage->examRecords()->create(['exam_name' => 'Other Branch Exam', 'attempt_number' => 1, 'exam_date' => now()->toDateString(), 'attempt_status' => 'appeared', 'result_status' => 'passed']);
    $this->actingAs(examControlBranchUser($fixture['branch']->id));
    $this->getJson('/api/v1/exam-control/students?exam_status=passed')->assertOk()
        ->assertJsonPath('summary.passed_students', 1)->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.enrollment_id', $fixture['enrollments']['passed']->id);
    $this->getJson('/api/v1/exam-control/students?exam_status=passed&batch_id='.$otherBatch->id)->assertNotFound();
    $admin = examControlBranchUser($fixture['branch']->id);
    $admin->update(['is_super_admin' => true]);
    $this->actingAs($admin)->getJson('/api/v1/exam-control/students?exam_status=passed')->assertOk()
        ->assertJsonPath('summary.passed_students', 2)->assertJsonPath('meta.total', 2);
});

it('searches the selected batch roster by student code or student name', function (): void {
    $fixture = examControlWorkflowFixture();
    $stage = CourseStage::query()->create([
        'course_id' => $fixture['course']->id,
        'code' => 'EXAM-'.$fixture['suffix'],
        'name' => 'Final Exam',
        'sequence_number' => 1,
        'duration_months' => 12,
        'is_active' => true,
        'is_mandatory' => true,
        'requires_exam' => true,
    ]);
    $enrollment = app(StudentEnrollmentService::class)->enroll($fixture['student'], [
        'course_id' => $fixture['course']->id,
        'batch_id' => $fixture['batch']->id,
        'enrollment_date' => '2026-11-20',
    ]);
    examControlStageRecord($enrollment, $stage, $fixture['batch']);
    $user = examControlBranchUser($fixture['branch']->id);
    $emptyCourse = Course::query()->create([
        'institute_id' => $fixture['institute']->id,
        'code' => 'EC-EMPTY-COURSE-'.$fixture['suffix'],
        'name' => 'Course Without Enrollments',
        'duration_months' => 6,
        'completion_period_months' => 9,
        'is_active' => true,
    ]);
    $emptyBatch = Batch::query()->create([
        'course_id' => $emptyCourse->id,
        'branch_id' => $fixture['branch']->id,
        'code' => 'EC-EMPTY-BATCH-'.$fixture['suffix'],
        'name' => 'Batch Without Enrollments',
        'starts_on' => now()->addMonth()->toDateString(),
        'expected_ends_on' => now()->addMonths(7)->toDateString(),
        'status' => 'upcoming',
    ]);

    $this->actingAs($user)->getJson('/api/v1/exam-control/batches')
        ->assertOk()
        ->assertJsonFragment(['id' => $fixture['course']->id, 'code' => $fixture['course']->code, 'name' => $fixture['course']->name])
        ->assertJsonFragment(['id' => $fixture['batch']->id, 'course_id' => $fixture['course']->id, 'name' => $fixture['batch']->name])
        ->assertJsonFragment(['id' => $emptyCourse->id, 'code' => $emptyCourse->code, 'name' => $emptyCourse->name])
        ->assertJsonFragment(['id' => $emptyBatch->id, 'course_id' => $emptyCourse->id, 'name' => $emptyBatch->name]);

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id.'&search=Workflow')
        ->assertOk()
        ->assertJsonPath('data.0.student.student_code', $fixture['student']->student_code)
        ->assertJsonPath('summary.students', 1)
        ->assertJsonPath('summary.exam_stages', 1)
        ->assertJsonPath('summary.eligible_students', 0)
        ->assertJsonPath('summary.retake_students', 0)
        ->assertJsonPath('summary.passed_students', 0)
        ->assertJsonPath('data.0.stages.0.stage.name', $stage->name);

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id.'&search='.$fixture['student']->student_code)
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id.'&search='.$fixture['student']->phone)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.student.phone', $fixture['student']->phone);

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id.'&search='.$fixture['student']->id)
        ->assertOk()
        ->assertJsonPath('data.0.student.id', $fixture['student']->id);

    // A direct numeric student ID lookup works without selecting course or batch.
    $this->actingAs($user)->getJson('/api/v1/exam-control/students?student_id='.$fixture['student']->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.student.id', $fixture['student']->id);

    // Course filtering also works without a text search, independently of batch selection.
    $this->actingAs($user)->getJson('/api/v1/exam-control/students?course_id='.$fixture['course']->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.course.id', $fixture['course']->id);

    // The roster loads by default with no search text or course/batch filter.
    $this->actingAs($user)->getJson('/api/v1/exam-control/students')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('summary.students', 1);

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id.'&search='.$enrollment->enrollment_code)
        ->assertOk()
        ->assertJsonPath('data.0.enrollment_code', $enrollment->enrollment_code);
});

it('allows staff to manually update exam status before the automatic eligibility date', function (): void {
    $fixture = examControlWorkflowFixture();
    $stage = CourseStage::query()->create([
        'course_id' => $fixture['course']->id,
        'code' => 'DURATION-'.$fixture['suffix'],
        'name' => 'Duration Exam',
        'sequence_number' => 1,
        'duration_months' => 12,
        'is_active' => true,
        'is_mandatory' => true,
        'requires_exam' => true,
    ]);
    $enrollment = app(StudentEnrollmentService::class)->enroll($fixture['student'], [
        'course_id' => $fixture['course']->id,
        'batch_id' => $fixture['batch']->id,
        'enrollment_date' => '2026-11-20',
    ]);
    $stageRecord = examControlStageRecord($enrollment, $stage, $fixture['batch']);
    $user = examControlBranchUser($fixture['branch']->id);
    $statusUrl = '/api/v1/exam-control/enrollments/'.$enrollment->id.'/stages/'.$stage->id.'/status';

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('data.0.stages.0.exam_eligibility.eligible', false)
        ->assertJsonPath('data.0.stages.0.exam_status', 'not_assessed');

    // Staff can record eligibility after reviewing the student's record even when automatic checks disagree.
    $this->actingAs($user)->patchJson($statusUrl, [
        'status' => 'eligible',
        'exam_name' => 'Manual Review Exam',
        'exam_date' => now()->toDateString(),
    ])->assertOk()->assertJsonPath('data.status', 'eligible')
        ->assertJsonPath('data.enrollment.id', $enrollment->id)
        ->assertJsonPath('data.semester.name', $stage->name);

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('data.0.stages.0.exam_eligibility.eligible', false)
        ->assertJsonPath('data.0.stages.0.exam_status', 'eligible')
        ->assertJsonPath('summary.eligible_students', 1);

    $this->actingAs($user)->patchJson($statusUrl, [
        'status' => 'passed',
        'remarks' => 'Manually recorded by the institute.',
    ])->assertOk()
        ->assertJsonPath('data.status', 'passed')
        ->assertJsonPath('data.exam.result_status', 'passed');

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('summary.students', 1)
        ->assertJsonPath('summary.exam_stages', 1)
        ->assertJsonPath('summary.passed_exams', 1)
        ->assertJsonPath('summary.passed_students', 1);

    expect($stageRecord->examRecords()->count())->toBe(1);
    $this->assertDatabaseHas('student_stage_histories', [
        'student_stage_record_id' => $stageRecord->id,
        'actor_user_id' => $user->id,
        'event_type' => 'exam_control_status_changed',
        'reason' => 'Manually recorded by the institute.',
    ]);
});

it('lists an enrollment before semester progress exists and creates progress when staff records exam eligibility', function (): void {
    $fixture = examControlWorkflowFixture();
    $stage = CourseStage::query()->create([
        'course_id' => $fixture['course']->id,
        'code' => 'NO-PROGRESS-'.$fixture['suffix'],
        'name' => 'Semester Without Progress',
        'sequence_number' => 1,
        'duration_months' => 12,
        'is_active' => true,
        'is_mandatory' => true,
        'requires_exam' => true,
    ]);
    $enrollment = app(StudentEnrollmentService::class)->enroll($fixture['student'], [
        'course_id' => $fixture['course']->id,
        'batch_id' => $fixture['batch']->id,
        'enrollment_date' => '2026-11-20',
    ]);
    $user = examControlBranchUser($fixture['branch']->id);
    $statusUrl = '/api/v1/exam-control/enrollments/'.$enrollment->id.'/stages/'.$stage->id.'/status';

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.stages.0.stage_status', 'not_recorded')
        ->assertJsonPath('data.0.stages.0.stage_record_id', null);

    $this->actingAs($user)->patchJson($statusUrl, ['status' => 'eligible'])
        ->assertOk()
        ->assertJsonPath('data.status', 'eligible')
        ->assertJsonPath('data.semester.name', $stage->name);

    expect($enrollment->stageRecords()->where('course_stage_id', $stage->id)->exists())->toBeTrue();
});

it('schedules eligible exams and records submitted papers and published outcomes', function (): void {
    $fixture = examControlWorkflowFixture();
    $fixture['course']->update(['duration_months' => 1]);
    $fixture['batch']->update(['starts_on' => now()->subMonths(2)->toDateString()]);
    $stage = CourseStage::query()->create([
        'course_id' => $fixture['course']->id,
        'code' => 'STATUS-'.$fixture['suffix'],
        'name' => 'Status Exam',
        'sequence_number' => 1,
        'duration_months' => 1,
        'is_active' => true,
        'is_mandatory' => true,
        'requires_exam' => true,
    ]);
    $enrollment = app(StudentEnrollmentService::class)->enroll($fixture['student'], [
        'course_id' => $fixture['course']->id,
        'batch_id' => $fixture['batch']->id,
        'enrollment_date' => '2026-01-01',
    ]);
    $stageRecord = examControlStageRecord($enrollment, $stage, $fixture['batch']);
    $user = examControlBranchUser($fixture['branch']->id);
    $statusUrl = '/api/v1/exam-control/enrollments/'.$enrollment->id.'/stages/'.$stage->id.'/status';

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('summary.eligible_students', 1)
        ->assertJsonPath('data.0.stages.0.exam_status', 'not_assessed');

    $this->actingAs($user)->patchJson($statusUrl, [
        'status' => 'eligible',
        'exam_name' => 'Final Exam',
        'exam_date' => now()->toDateString(),
        'total_marks' => 100,
    ])->assertOk()->assertJsonPath('data.exam.attempt_status', 'scheduled');

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('summary.eligible_students', 1);

    $this->actingAs($user)->patchJson($statusUrl, ['status' => 'paper_submitted'])
        ->assertOk()->assertJsonPath('data.exam.attempt_status', 'appeared');
    $this->actingAs($user)->patchJson($statusUrl, [
        'status' => 'failed',
        'obtained_marks' => 45,
    ])->assertOk()->assertJsonPath('data.exam.result_status', 'failed');

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('summary.retake_students', 1);

    // A failed result is immutable; staff must create an explicit retake attempt.
    $this->actingAs($user)->patchJson($statusUrl, [
        'status' => 'eligible',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('status');
    expect($stageRecord->examRecords()->count())->toBe(1);

    $this->actingAs($user)->patchJson($statusUrl, [
        'status' => 'retake',
        'exam_name' => 'Final Exam Supplementary',
        'exam_date' => now()->addWeek()->toDateString(),
        'total_marks' => 100,
    ])->assertOk()
        ->assertJsonPath('data.exam.attempt_number', 2)
        ->assertJsonPath('data.exam.attempt_status', 'scheduled');

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('summary.retake_students', 1);

    $this->actingAs($user)->patchJson($statusUrl, [
        'status' => 'passed',
        'obtained_marks' => 85,
        'grade' => 'A',
    ])->assertOk()
        ->assertJsonPath('data.exam.attempt_number', 2)
        ->assertJsonPath('data.exam.result_status', 'passed');

    $this->assertDatabaseHas('student_stage_histories', [
        'student_stage_record_id' => $stageRecord->id,
        'actor_user_id' => $user->id,
        'event_type' => 'exam_control_status_changed',
    ]);
});

