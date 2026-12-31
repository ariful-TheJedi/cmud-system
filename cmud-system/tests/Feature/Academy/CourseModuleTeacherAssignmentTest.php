<?php

namespace Tests\Feature\Academy;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Academy\Subject;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Covers independent modules and their course, stage, and teacher pivot assignments. */
class CourseModuleTeacherAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::query()->create([
            'name' => 'Academy Catalog Administrator',
            'email' => 'academy-catalog-admin@example.test',
            'password' => 'password',
            'is_active' => true,
            'is_super_admin' => true,
        ]));
    }

    public function test_independent_module_can_be_reused_by_courses_and_assigned_to_a_teacher(): void
    {
        $institute = $this->createInstitute();
        $firstCourse = $this->createCourse($institute, 'MODULE-COURSE-ONE');
        $secondCourse = $this->createCourse($institute, 'MODULE-COURSE-TWO');

        $createdCourse = $this->postJson('/api/v1/academy-catalog/courses', [
            'code' => 'AUTO-INSTITUTE-COURSE',
            'name' => 'Automatically Assigned Course',
            'duration_months' => 6,
            'completion_period_months' => 9,
            'course_mode' => 'offline',
            'status' => 'draft',
        ])->assertCreated()->assertJsonPath('data.institute_id', $institute->id);

        $this->assertDatabaseHas('courses', [
            'id' => $createdCourse->json('data.id'),
            'institute_id' => $institute->id,
        ]);

        $this->postJson('/api/v1/academy-catalog/courses', [
            'code' => 'INVALID-COURSE-VALIDITY',
            'name' => 'Invalid Course Validity',
            'duration_months' => 6,
            'completion_period_months' => 6,
            'course_mode' => 'offline',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('completion_period_months');

        $this->putJson('/api/v1/academy-catalog/courses/'.$firstCourse->id, [
            'duration_months' => 9,
        ])->assertUnprocessable()->assertJsonValidationErrors('completion_period_months');

        $created = $this->postJson('/api/v1/academy-catalog/subjects', [
            'code' => 'SHARED-MODULE',
            'name' => 'Shared Module',
        ])->assertCreated()->assertJsonPath('data.name', 'Shared Module');
        $subjectId = (int) $created->json('data.id');
        $subject = Subject::query()->findOrFail($subjectId);
        $this->assertCount(0, $subject->courses);

        foreach ([$firstCourse, $secondCourse] as $course) {
            $this->putJson('/api/v1/academy-catalog/courses/'.$course->id, [
                'subject_ids' => [$subjectId],
            ])->assertOk();
        }

        $this->assertDatabaseCount('course_subject', 2);
        $this->getJson('/api/v1/academy-catalog/subjects/'.$subjectId)
            ->assertOk()
            ->assertJsonCount(2, 'data.courses');
        $this->getJson('/api/v1/academy-catalog/subjects')
            ->assertOk()
            ->assertJsonPath('data.0.id', $subjectId)
            ->assertJsonCount(2, 'data.0.courses');
        $this->getJson('/api/v1/academy-catalog/subjects?search=MODULE-COURSE-ONE')
            ->assertOk()
            ->assertJsonPath('data.0.id', $subjectId);
        $this->getJson('/api/v1/academy-catalog/subjects?search=missing-module')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->putJson('/api/v1/academy-catalog/subjects/'.$subjectId, [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->postJson('/api/v1/academy-catalog/teachers', [
            'teacher_code' => 'SHARED-MODULE-TEACHER',
            'full_name' => 'Module Instructor',
            'phone' => '01700001002',
            'subject_assignments' => [[
                'subject_id' => $subjectId,
                'teaching_role' => 'Lead instructor',
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('subject_teacher', [
            'subject_id' => $subjectId,
            'teaching_role' => 'Lead instructor',
            'is_active' => true,
        ]);
    }

    public function test_independent_module_can_be_assigned_to_stages_in_different_courses(): void
    {
        $institute = $this->createInstitute();
        $firstCourse = $this->createCourse($institute, 'STAGE-COURSE-ONE');
        $secondCourse = $this->createCourse($institute, 'STAGE-COURSE-TWO');
        $subjectId = (int) $this->postJson('/api/v1/academy-catalog/subjects', [
            'code' => 'REUSED-STAGE-MODULE',
            'name' => 'Reusable Stage Module',
        ])->assertCreated()->json('data.id');

        $stageIds = [];
        foreach ([[$firstCourse, 'FIRST-STAGE'], [$secondCourse, 'SECOND-STAGE']] as [$course, $code]) {
            $stage = $this->postJson('/api/v1/academy-catalog/courses/'.$course->id.'/stages', [
                'code' => $code,
                'name' => 'Semester One',
                'sequence_number' => 1,
                'duration_months' => 3,
                'subject_ids' => [$subjectId],
            ])->assertCreated()->assertJsonPath('data.subjects.0.id', $subjectId);
            $stageIds[] = (int) $stage->json('data.id');
        }

        $this->assertDatabaseCount('course_stage_subject', 2);
        $this->assertSame(2, Subject::query()->findOrFail($subjectId)->courseStages()->count());
        $this->assertNotSame($stageIds[0], $stageIds[1]);
    }

    public function test_course_stage_certificate_setting_can_be_enabled_and_disabled(): void
    {
        $institute = $this->createInstitute();
        $course = $this->createCourse($institute, 'STAGE-CERTIFICATE-COURSE');

        $stage = $this->postJson('/api/v1/academy-catalog/courses/'.$course->id.'/stages', [
            'code' => 'CERTIFICATE-SEMESTER-ONE',
            'name' => 'Certificate Semester',
            'sequence_number' => 1,
            'duration_months' => 3,
            'certificate_enabled' => true,
        ])->assertCreated()->assertJsonPath('data.certificate_enabled', true);

        $stageId = (int) $stage->json('data.id');
        $this->assertDatabaseHas('course_stages', [
            'id' => $stageId,
            'certificate_enabled' => true,
        ]);

        $this->putJson('/api/v1/academy-catalog/courses/'.$course->id.'/stages/'.$stageId, [
            'certificate_enabled' => false,
        ])->assertOk()->assertJsonPath('data.certificate_enabled', false);

        $this->assertDatabaseHas('course_stages', [
            'id' => $stageId,
            'certificate_enabled' => false,
        ]);
    }

    public function test_course_stage_exam_requirement_can_be_enabled_and_disabled(): void
    {
        $institute = $this->createInstitute();
        $course = $this->createCourse($institute, 'STAGE-EXAM-COURSE');

        $stage = $this->postJson('/api/v1/academy-catalog/courses/'.$course->id.'/stages', [
            'code' => 'EXAM-SEMESTER-ONE',
            'name' => 'Exam Semester',
            'sequence_number' => 1,
            'duration_months' => 3,
            'requires_exam' => true,
        ])->assertCreated()->assertJsonPath('data.requires_exam', true);

        $stageId = (int) $stage->json('data.id');
        $this->assertDatabaseHas('course_stages', ['id' => $stageId, 'requires_exam' => true]);

        $this->putJson('/api/v1/academy-catalog/courses/'.$course->id.'/stages/'.$stageId, [
            'requires_exam' => false,
        ])->assertOk()->assertJsonPath('data.requires_exam', false);

        $this->assertDatabaseHas('course_stages', ['id' => $stageId, 'requires_exam' => false]);
    }

    public function test_single_semester_course_exam_requirement_is_saved_and_existing_active_enrollments_reach_the_exam_roster(): void
    {
        $institute = $this->createInstitute();
        $course = $this->createCourse($institute, 'SINGLE-SEMESTER-EXAM-COURSE');
        $subjectId = (int) $this->postJson('/api/v1/academy-catalog/subjects', [
            'code' => 'SINGLE-SEMESTER-EXAM-MODULE', 'name' => 'Single Semester Exam Module',
        ])->assertCreated()->json('data.id');
        $course->subjects()->attach($subjectId);
        $branch = Branch::query()->create([
            'institute_id' => $institute->id, 'code' => 'SINGLE-EXAM-BRANCH', 'name' => 'Single Exam Branch',
            'phone' => '01700001004', 'address' => 'Single exam test branch', 'is_active' => true,
        ]);
        $course->branches()->attach($branch->id);
        $batch = Batch::query()->create([
            'course_id' => $course->id, 'branch_id' => $branch->id,
            'code' => 'SINGLE-EXAM-BATCH', 'name' => 'Single Exam Batch',
            'starts_on' => now()->subMonths(8)->toDateString(),
            'expected_ends_on' => now()->subMonths(2)->toDateString(), 'status' => 'active',
        ]);
        $student = Student::query()->create([
            'institute_id' => $institute->id, 'admission_branch_id' => $branch->id,
            'student_code' => 'SINGLE-EXAM-STUDENT', 'admission_date' => now()->subYear()->toDateString(),
            'full_name' => 'Single Semester Exam Student', 'phone' => '01700001005', 'status' => 'active',
        ]);
        $enrollment = Enrollment::query()->create([
            'enrollment_code' => 'SINGLE-EXAM-ENROLLMENT', 'student_id' => $student->id,
            'course_id' => $course->id, 'branch_id' => $branch->id, 'batch_id' => $batch->id,
            'enrollment_date' => now()->subMonths(8)->toDateString(),
            'starts_on' => now()->subMonths(8)->toDateString(),
            'expected_completion_on' => now()->subMonths(2)->toDateString(),
            'completion_deadline_on' => now()->addMonths(1)->toDateString(),
            'status' => 'ongoing', 'is_active' => true,
        ]);

        $this->putJson('/api/v1/academy-catalog/courses/'.$course->id, [
            'structure_type' => 'single', 'single_requires_exam' => true, 'subject_ids' => [$subjectId],
        ])->assertOk();

        $stage = $course->stages()->where('code', 'COURSE-SINGLE-SEMESTER')->firstOrFail();
        $this->assertTrue($stage->requires_exam);
        $this->assertDatabaseHas('course_stage_subject', ['course_stage_id' => $stage->id, 'subject_id' => $subjectId]);
        $this->assertDatabaseHas('student_stage_records', [
            'enrollment_id' => $enrollment->id,
            'course_stage_id' => $stage->id,
            'status' => 'ongoing',
        ]);
        $this->getJson('/api/v1/exam-control/students?course_id='.$course->id)
            ->assertOk()
            ->assertJsonPath('data.0.enrollment_id', $enrollment->id)
            ->assertJsonPath('data.0.stages.0.exam_eligibility.eligible', true);

        $this->putJson('/api/v1/academy-catalog/courses/'.$course->id, [
            'structure_type' => 'single', 'single_requires_exam' => false, 'subject_ids' => [$subjectId],
        ])->assertOk();
        $this->assertDatabaseHas('course_stages', ['id' => $stage->id, 'requires_exam' => false]);
        $this->getJson('/api/v1/exam-control/students?course_id='.$course->id)
            ->assertOk()->assertJsonCount(0, 'data');
    }

    private function createInstitute(): Institute
    {
        return Institute::query()->create([
            'code' => 'MODULE-TEST-INSTITUTE',
            'name' => 'Module Test Institute',
            'phone' => '01700001001',
            'email' => 'module-test@example.test',
            'address' => 'Test address',
            'is_active' => true,
        ]);
    }

    private function createCourse(Institute $institute, string $code): Course
    {
        return Course::query()->create([
            'institute_id' => $institute->id,
            'code' => $code,
            'name' => $code,
            'duration_months' => 6,
            'completion_period_months' => 9,
            'course_mode' => 'offline',
            'is_active' => true,
        ]);
    }
}
