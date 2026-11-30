<?php

namespace Tests\Feature\Academy;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Finance\PaymentMethod;
use App\Models\Finance\StudentTuitionPayment;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use App\Modules\Academy\Services\Enrollments\StudentEnrollmentService;
use App\Modules\Finance\Services\StudentFinance\StudentPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentEnrollmentRulesTest extends TestCase
{
    use RefreshDatabase;

    private Institute $institute;

    private Branch $branch;

    private Course $course;

    private Batch $batch;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institute = Institute::query()->create([
            'code' => 'ENROLLMENT-RULES-INSTITUTE',
            'name' => 'Enrollment Rules Institute',
            'phone' => '01700000031',
            'email' => 'enrollment-rules@example.test',
            'address' => 'Test address',
            'is_active' => true,
        ]);

        $this->branch = Branch::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-BRANCH',
            'name' => 'Enrollment Rules Branch',
            'phone' => '01700000032',
            'address' => 'Test branch address',
            'is_active' => true,
        ]);

        $this->course = Course::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-COURSE',
            'name' => 'Enrollment Rules Course',
            'duration_months' => 12,
            'completion_period_months' => 15,
            'is_active' => true,
        ]);

        $this->batch = Batch::query()->create([
            'course_id' => $this->course->id,
            'branch_id' => $this->branch->id,
            'code' => 'ENROLLMENT-RULES-BATCH',
            'name' => 'Enrollment Rules Batch',
            'starts_on' => '2026-12-01',
            'expected_ends_on' => '2027-12-01',
            'status' => 'open',
        ]);

        $this->createCoursePrice('1000.00');

        $this->student = $this->createStudent('STU-ENROLLMENT-RULES-001');
    }

    public function test_it_looks_up_an_exact_student_id_and_returns_enrollment_branch_details(): void
    {
        $this->getJson('/api/v1/students/'.$this->student->student_code.'/enrollment-lookup')
            ->assertOk()
            ->assertJsonPath('data.student_code', $this->student->student_code)
            ->assertJsonPath('data.full_name', $this->student->full_name)
            ->assertJsonPath('data.eligible_for_enrollment', true)
            ->assertJsonPath('data.admission_branch.id', $this->branch->id);
    }

    public function test_it_rejects_an_unknown_student_id_for_lookup_and_enrollment(): void
    {
        $this->getJson('/api/v1/students/UNKNOWN-STUDENT-ID/enrollment-lookup')
            ->assertNotFound();

        $this->postJson('/api/v1/students/UNKNOWN-STUDENT-ID/enrollments', [
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-11-20',
        ])->assertNotFound();

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_it_enrolls_an_eligible_student_in_an_available_course_batch(): void
    {
        $response = $this->postEnrollment();

        $response
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'pending_payment')
            ->assertJsonPath('data.enrollment.branch_id', $this->branch->id);

        $this->assertDatabaseHas('enrollments', [
            'student_id' => $this->student->id,
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'status' => 'pending_payment',
        ]);
        $enrollment = Enrollment::query()->where('student_id', $this->student->id)->firstOrFail();
        $this->assertSame('2027-12-01', $enrollment->expected_completion_on->toDateString());
        $this->assertSame('2028-03-01', $enrollment->completion_deadline_on->toDateString());
        $this->assertSame(0, $enrollment->stageRecords()->count());
    }

    public function test_it_allows_a_student_to_enroll_in_multiple_courses(): void
    {
        $otherCourse = Course::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-COURSE-OTHER',
            'name' => 'Other Course',
            'duration_months' => 12,
            'completion_period_months' => 15,
            'is_active' => true,
        ]);
        CoursePriceVersion::query()->create([
            'course_id' => $otherCourse->id,
            'branch_id' => $this->branch->id,
            'version_number' => 1,
            'amount' => '1500.00',
            'effective_from' => '2025-01-01',
            'status' => 'approved',
        ]);
        $otherBatch = Batch::query()->create([
            'course_id' => $otherCourse->id,
            'branch_id' => $this->branch->id,
            'code' => 'ENROLLMENT-RULES-BATCH-OTHER',
            'name' => 'Other Course Batch',
            'starts_on' => '2027-01-01',
            'expected_ends_on' => '2028-01-01',
            'status' => 'upcoming',
        ]);

        $this->postEnrollment()->assertCreated();
        $this->postEnrollment($otherCourse, $otherBatch)->assertCreated();

        $this->assertSame(2, $this->student->enrollments()->count());
    }

    public function test_it_rejects_each_active_enrollment_status_as_a_duplicate(): void
    {
        foreach (['enrolled', 'ongoing', 'on_hold'] as $index => $status) {
            $student = $index === 0
                ? $this->student
                : $this->createStudent('STU-ENROLLMENT-RULES-ACTIVE-'.$index);
            $this->createEnrollment('ENR-RULES-ACTIVE-'.$index, $status, $student);

            $this->postEnrollment(null, null, $student)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('course_id');
        }
    }

    public function test_it_allows_a_new_enrollment_after_any_terminal_enrollment_status(): void
    {
        foreach (['completed', 'discontinued', 'cancelled'] as $index => $status) {
            $student = $index === 0
                ? $this->student
                : $this->createStudent('STU-ENROLLMENT-RULES-TERMINAL-'.$index);
            $this->createEnrollment('ENR-RULES-TERMINAL-'.$index, $status, $student);

            $this->postEnrollment(null, null, $student)->assertCreated();
        }
    }

    public function test_a_registered_student_is_eligible_for_enrollment(): void
    {
        $this->student->update(['status' => 'registered']);

        $this->postEnrollment()->assertCreated();
    }

    public function test_it_rejects_deactivated_and_suspended_students(): void
    {
        foreach (['deactivated', 'suspended'] as $status) {
            $this->student->update(['status' => $status]);

            $this->postEnrollment()
                ->assertUnprocessable()
                ->assertJsonValidationErrors('student');
        }

        $this->assertSame(0, $this->student->enrollments()->count());
    }

    public function test_it_rejects_an_inactive_course(): void
    {
        $this->course->update(['is_active' => false]);

        $this->postEnrollment()
            ->assertUnprocessable()
            ->assertJsonValidationErrors('course_id');
    }

    public function test_it_rejects_completed_and_cancelled_batches(): void
    {
        foreach (['completed', 'cancelled', 'inactive'] as $status) {
            $this->batch->update(['status' => $status]);

            $this->postEnrollment()
                ->assertUnprocessable()
                ->assertJsonValidationErrors('batch_id');
        }
    }

    public function test_it_rejects_enrollment_when_a_configured_batch_capacity_is_full(): void
    {
        $this->batch->update(['capacity' => 1]);
        $anotherStudent = $this->createStudent('STU-ENROLLMENT-RULES-002');
        $this->createEnrollment(
            'ENR-RULES-CAPACITY-001',
            'ongoing',
            $anotherStudent,
        );

        $this->postEnrollment()
            ->assertUnprocessable()
            ->assertJsonValidationErrors('batch_id');
    }

    public function test_it_rejects_a_batch_that_does_not_belong_to_the_selected_course(): void
    {
        $otherCourse = Course::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-COURSE-OTHER',
            'name' => 'Other Course',
            'duration_months' => 12,
            'completion_period_months' => 15,
            'is_active' => true,
        ]);
        $this->batch->update(['course_id' => $otherCourse->id]);

        $this->postEnrollment()
            ->assertUnprocessable()
            ->assertJsonValidationErrors('batch_id');
    }

    public function test_it_rejects_a_course_from_another_student_institute(): void
    {
        $otherInstitute = Institute::query()->create([
            'code' => 'ENROLLMENT-RULES-OTHER-INSTITUTE',
            'name' => 'Other Institute',
            'phone' => '01700000033',
            'email' => 'other-enrollment-rules@example.test',
            'address' => 'Other test address',
            'is_active' => true,
        ]);
        $otherCourse = Course::query()->create([
            'institute_id' => $otherInstitute->id,
            'code' => 'ENROLLMENT-RULES-COURSE-OTHER-INSTITUTE',
            'name' => 'Other Institute Course',
            'duration_months' => 12,
            'completion_period_months' => 15,
            'is_active' => true,
        ]);
        $this->batch->update(['course_id' => $otherCourse->id]);

        $this->postEnrollment($otherCourse, $this->batch)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('course_id');
    }

    public function test_it_rejects_a_batch_branch_from_another_institute(): void
    {
        $otherInstitute = Institute::query()->create([
            'code' => 'ENROLLMENT-RULES-OTHER-INSTITUTE',
            'name' => 'Other Institute',
            'phone' => '01700000033',
            'email' => 'other-enrollment-rules@example.test',
            'address' => 'Other test address',
            'is_active' => true,
        ]);
        $otherBranch = Branch::query()->create([
            'institute_id' => $otherInstitute->id,
            'code' => 'ENROLLMENT-RULES-OTHER-BRANCH',
            'name' => 'Other Institute Branch',
            'phone' => '01700000034',
            'address' => 'Other branch address',
            'is_active' => true,
        ]);
        $this->batch->update(['branch_id' => $otherBranch->id]);

        $this->postEnrollment()
            ->assertUnprocessable()
            ->assertJsonValidationErrors('batch_id');
    }

    public function test_student_admission_does_not_require_a_course_to_be_selected(): void
    {
        $this->course->update(['is_active' => false]);

        $this->postJson('/api/v1/student/admission', [
            'student_code' => 'STU-ENROLLMENT-RULES-NEW',
            'admission_branch_id' => $this->branch->id,
            'full_name' => 'New Enrollment Rules Student',
            'phone_numbers' => ['01712345678'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.student.full_name', 'New Enrollment Rules Student');

        $this->assertDatabaseHas('students', [
            'student_code' => 'STU-ENROLLMENT-RULES-NEW',
        ]);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_batch_catalog_displays_enrolled_student_count_and_course_assignment(): void
    {
        $this->postEnrollment()->assertCreated();

        $batchResponse = $this->postJson('/api/v1/academy-catalog/batches', [
            'course_id' => $this->course->id,
            'branch_id' => $this->branch->id,
            'code' => 'ENROLLMENT-RULES-ASSIGNED-BATCH',
            'name' => 'Assigned Course Batch',
            'starts_on' => '2026-12-01',
            'expected_ends_on' => '2027-12-01',
            'capacity' => null,
            'status' => 'open',
        ])->assertCreated()
            ->assertJsonPath('data.course_id', $this->course->id)
            ->assertJsonPath('data.capacity', null);

        $response = $this->getJson('/api/v1/academy-catalog/batches?per_page=15')->assertOk();

        $response->assertJsonFragment([
            'id' => $this->batch->id,
            'course_id' => $this->course->id,
            'enrolled_students_count' => 1,
        ]);
        $this->getJson('/api/v1/academy-catalog/batches/'.$batchResponse->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.course.id', $this->course->id)
            ->assertJsonPath('data.enrolled_students_count', 0);
    }

    public function test_a_batch_links_its_course_to_its_branch_without_a_separate_assignment(): void
    {
        $unassignedBranch = Branch::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-UNASSIGNED',
            'name' => 'Unassigned Branch',
            'phone' => '01700000099',
            'address' => 'Unassigned branch address',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/academy-catalog/batches', [
            'course_id' => $this->course->id,
            'branch_id' => $unassignedBranch->id,
            'code' => 'UNASSIGNED-COURSE-BATCH',
            'name' => 'Invalid branch batch',
            'starts_on' => '2026-12-01',
            'expected_ends_on' => '2027-12-01',
            'status' => 'open',
        ])->assertCreated()->assertJsonPath('data.branch_id', $unassignedBranch->id);
    }

    public function test_enrollment_cannot_be_activated_without_a_confirmed_initial_payment(): void
    {
        $enrollment = app(StudentEnrollmentService::class)->enroll($this->student, [
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-11-20',
        ]);

        $this->patchJson('/api/v1/enrollments/'.$enrollment->id.'/status', [
            'status' => 'enrolled',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('enrollments', [
            'id' => $enrollment->id,
            'status' => 'pending_payment',
            'is_active' => false,
        ]);
        $this->assertDatabaseCount('student_tuition_payments', 0);
    }

    public function test_a_partial_confirmed_initial_tuition_payment_allows_enrollment_activation(): void
    {
        $enrollment = app(StudentEnrollmentService::class)->enroll($this->student, [
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-11-20',
        ]);
        StudentTuitionPayment::query()->create([
            'enrollment_id' => $enrollment->id,
            'payment_number' => 'PENDING-INITIAL-'.$enrollment->id,
            'payment_method_id' => PaymentMethod::query()->create([
                'institute_id' => $this->institute->id,
                'code' => 'INITIAL-CASH-'.$enrollment->id,
                'name' => 'Cash',
                'is_active' => true,
            ])->id,
            'amount' => '100.00',
            'paid_at' => now(),
            'status' => 'pending',
            'recorded_by' => User::query()->create([
                'name' => 'Initial Payment Recorder',
                'email' => 'initial-payment-'.$enrollment->id.'@example.test',
                'password' => 'password',
                'is_active' => true,
            ])->id,
        ]);

        $this->patchJson('/api/v1/enrollments/'.$enrollment->id.'/status', [
            'status' => 'enrolled',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $cashier = User::query()->create([
            'name' => 'Enrollment Cashier',
            'email' => 'enrollment-cashier-'.$enrollment->id.'@example.test',
            'password' => 'password',
            'is_active' => true,
            'branch_id' => $this->branch->id,
        ]);
        $cashMethod = PaymentMethod::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'CASH-INITIAL-'.$enrollment->id,
            'name' => 'Cash',
            'is_active' => true,
        ]);

        app(StudentPaymentService::class)->createTuitionPayment([
            'student_id' => $this->student->student_code,
            'enrollment_id' => $enrollment->id,
            'amount' => '100.00',
            'paid_at' => now()->toDateTimeString(),
            'payment_method_id' => $cashMethod->id,
            'idempotency_key' => 'confirmed-initial-'.$enrollment->id,
        ], $cashier);

        $this->assertDatabaseHas('enrollments', [
            'id' => $enrollment->id,
            'status' => 'enrolled',
            'is_active' => true,
        ]);
    }

    public function test_an_unused_batch_can_be_deleted_but_an_enrolled_batch_is_protected(): void
    {
        $this->postJson('/api/v1/academy-catalog/batches', [
            'course_id' => $this->course->id,
            'branch_id' => $this->branch->id,
            'code' => 'ENROLLMENT-RULES-DELETE-BATCH',
            'name' => 'Unused Batch',
            'starts_on' => '2026-12-01',
            'expected_ends_on' => '2027-12-01',
            'status' => 'open',
        ])->assertCreated();

        $deletableBatch = Batch::query()->where('code', 'ENROLLMENT-RULES-DELETE-BATCH')->firstOrFail();
        $this->deleteJson('/api/v1/academy-catalog/batches/'.$deletableBatch->id)->assertOk();
        $this->assertDatabaseMissing('batches', ['id' => $deletableBatch->id]);

        $this->postEnrollment()->assertCreated();
        $this->deleteJson('/api/v1/academy-catalog/batches/'.$this->batch->id)
            ->assertConflict()
            ->assertJsonPath('message', 'This batch is in use and cannot be deleted.');
        $this->assertDatabaseHas('batches', ['id' => $this->batch->id]);
    }

    private function postEnrollment(
        ?Course $course = null,
        ?Batch $batch = null,
        ?Student $student = null,
    ): TestResponse {
        $student ??= $this->student;

        return $this->postJson(
            '/api/v1/students/'.$student->student_code.'/enrollments',
            [
                'course_id' => ($course ?? $this->course)->id,
                'batch_id' => ($batch ?? $this->batch)->id,
                'enrollment_date' => '2026-11-20',
            ],
        );
    }

    private function createCoursePrice(string $amount): CoursePriceVersion
    {
        return CoursePriceVersion::query()->firstOrCreate(
            ['course_id' => $this->course->id, 'branch_id' => $this->branch->id, 'version_number' => 1],
            ['amount' => $amount, 'effective_from' => '2025-01-01', 'status' => 'approved'],
        );
    }

    private function createStudent(string $studentCode): Student
    {
        return Student::query()->create([
            'institute_id' => $this->institute->id,
            'admission_branch_id' => $this->branch->id,
            'student_code' => $studentCode,
            'admission_date' => '2026-01-01',
            'full_name' => 'Enrollment Rules Student',
            'phone' => '01712345000',
            'status' => 'active',
        ]);
    }

    private function createEnrollment(
        string $enrollmentCode,
        string $status,
        ?Student $student = null,
    ): void {
        ($student ?? $this->student)->enrollments()->create([
            'enrollment_code' => $enrollmentCode,
            'course_id' => $this->course->id,
            'branch_id' => $this->branch->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-01-01',
            'starts_on' => '2026-12-01',
            'expected_completion_on' => '2028-03-01',
            'completion_deadline_on' => '2028-03-01',
            'completed_on' => $status === 'completed' ? '2028-03-01' : null,
            'status' => $status,
            'is_active' => in_array($status, ['enrolled', 'ongoing', 'on_hold'], true),
        ]);
    }
}
