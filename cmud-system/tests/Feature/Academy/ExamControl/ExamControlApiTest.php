<?php

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\CourseStage;
use App\Models\Academy\Student;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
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
    return User::query()->create([
        'name' => 'Exam Control Staff',
        'email' => 'exam-staff-'.Str::lower(Str::random(8)).'@example.test',
        'password' => 'test-password',
        'is_active' => true,
        'is_super_admin' => false,
        'branch_id' => $branchId,
    ]);
}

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
        ->assertJsonPath('data.0.stages.0.stage.name', $stage->name);

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id.'&search='.$fixture['student']->student_code)
        ->assertOk()
        ->assertJsonCount(1, 'data');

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
    $stageRecord = $enrollment->stageRecords()->where('course_stage_id', $stage->id)->firstOrFail();
    $user = examControlBranchUser($fixture['branch']->id);

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('data.0.stages.0.exam_eligibility.eligible', false);

    $this->actingAs($user)->patchJson('/api/v1/exam-control/stages/'.$stageRecord->id.'/status', [
        'status' => 'passed',
        'remarks' => 'Manually recorded by the institute.',
    ])->assertOk()
        ->assertJsonPath('data.status', 'passed')
        ->assertJsonPath('data.exam.result_status', 'passed');

    $this->actingAs($user)->getJson('/api/v1/exam-control/students?batch_id='.$fixture['batch']->id)
        ->assertOk()
        ->assertJsonPath('summary.students', 1)
        ->assertJsonPath('summary.exam_stages', 1)
        ->assertJsonPath('summary.passed_exams', 1);

    expect($stageRecord->examRecords()->count())->toBe(1);
    $this->assertDatabaseHas('student_stage_histories', [
        'student_stage_record_id' => $stageRecord->id,
        'event_type' => 'exam_control_status_changed',
        'reason' => 'Manually recorded by the institute.',
    ]);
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
    $stageRecord = $enrollment->stageRecords()->where('course_stage_id', $stage->id)->firstOrFail();
    $user = examControlBranchUser($fixture['branch']->id);

    $this->actingAs($user)->patchJson('/api/v1/exam-control/stages/'.$stageRecord->id.'/status', [
        'status' => 'eligible',
        'exam_name' => 'Final Exam',
        'exam_date' => now()->toDateString(),
        'total_marks' => 100,
    ])->assertOk()->assertJsonPath('data.exam.attempt_status', 'scheduled');

    $this->actingAs($user)->patchJson('/api/v1/exam-control/stages/'.$stageRecord->id.'/status', ['status' => 'paper_submitted'])
        ->assertOk()->assertJsonPath('data.exam.attempt_status', 'appeared');
    $this->actingAs($user)->patchJson('/api/v1/exam-control/stages/'.$stageRecord->id.'/status', [
        'status' => 'passed',
        'obtained_marks' => 85,
        'grade' => 'A',
    ])->assertOk()->assertJsonPath('data.exam.result_status', 'passed');

    $this->assertDatabaseHas('student_stage_histories', [
        'student_stage_record_id' => $stageRecord->id,
        'event_type' => 'exam_control_status_changed',
    ]);
});

