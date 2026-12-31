<?php

namespace Tests\Feature\Academy;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Academy\CourseStage;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    private PaymentMethod $cashMethod;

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
        $this->course->branches()->attach($this->branch);
        $this->cashMethod = PaymentMethod::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-CASH',
            'name' => 'Cash',
            'is_active' => true,
        ]);
        $this->actingAs(User::query()->create([
            'name' => 'Enrollment Test Administrator', 'email' => 'enrollment-admin@example.test',
            'password' => 'password', 'is_active' => true, 'is_super_admin' => true,
        ]));

        $this->student = $this->createStudent('STU-ENROLLMENT-RULES-001');
    }

    public function test_it_looks_up_an_exact_student_id_and_returns_enrollment_branch_details(): void
    {
        $this->getJson('/api/v1/students/'.$this->student->student_code.'/enrollment-lookup')
            ->assertOk()
            ->assertJsonPath('data.student_code', $this->student->student_code)
            ->assertJsonPath('data.full_name', $this->student->full_name)
            ->assertJsonPath('data.eligible_for_enrollment', true)
            ->assertJsonPath('data.unavailable_course_ids', [])
            ->assertJsonPath('data.admission_branch.id', $this->branch->id);
    }

    public function test_student_lookup_hides_courses_with_a_current_valid_enrollment_but_not_expired_ones(): void
    {
        $this->createEnrollment('LOOKUP-CURRENT-ENROLLMENT', 'ongoing');
        $expired = $this->createEnrollment('LOOKUP-EXPIRED-ENROLLMENT', 'on_hold');
        $expired->forceFill(['completion_deadline_on' => now()->subDay()->toDateString()])->save();

        $this->getJson('/api/v1/students/'.$this->student->student_code.'/enrollment-lookup')
            ->assertOk()
            ->assertJsonPath('data.unavailable_course_ids', [$this->course->id]);
    }

    public function test_it_rejects_an_unknown_student_id_for_lookup_and_enrollment(): void
    {
        $this->getJson('/api/v1/students/UNKNOWN-STUDENT-ID/enrollment-lookup')
            ->assertNotFound();

        $this->postJson('/api/v1/students/UNKNOWN-STUDENT-ID/enrollments', [
            'enrollment_code' => 'UNKNOWN-STUDENT-ENR',
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-11-20',
            ...$this->initialCashPayment(),
        ])->assertNotFound();

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_it_enrolls_an_eligible_student_in_an_available_course_batch(): void
    {
        $response = $this->postEnrollment();

        $response
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'enrolled')
            ->assertJsonPath('data.enrollment.branch_id', $this->branch->id);
        $response->assertJsonPath('data.initial_payment.status', 'confirmed');

        $manualEnrollmentCode = $response->json('data.enrollment.enrollment_code');
        expect($manualEnrollmentCode)->toStartWith('MANUAL-ENR-');
        $this->assertDatabaseHas('enrollments', [
            'enrollment_code' => $manualEnrollmentCode,
            'student_id' => $this->student->id,
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'status' => 'enrolled',
        ]);
        $this->assertDatabaseCount('student_tuition_payments', 1);
        $enrollment = Enrollment::query()->where('student_id', $this->student->id)->firstOrFail();
        $this->assertSame('2027-12-01', $enrollment->expected_completion_on->toDateString());
        $this->assertSame('2028-03-01', $enrollment->completion_deadline_on->toDateString());
        $this->assertSame(0, $enrollment->stageRecords()->count());

        $this->postJson('/api/v1/students/'.$this->student->student_code.'/enrollments', [
            'enrollment_code' => $manualEnrollmentCode,
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-11-20',
            ...$this->initialCashPayment(),
        ])->assertUnprocessable()->assertJsonValidationErrors('enrollment_code');
    }

    public function test_batch_admission_dates_do_not_block_enrollment_when_the_batch_is_available(): void
    {
        $this->batch->update([
            'admission_opens_on' => '2026-01-01',
            'admission_closes_on' => '2026-10-31',
        ]);

        $this->postEnrollment()->assertCreated()
            ->assertJsonPath('data.enrollment.batch_id', $this->batch->id)
            ->assertJsonPath('data.enrollment.status', 'enrolled');
    }

    public function test_paid_single_semester_enrollment_appears_on_the_exam_roster_after_course_duration(): void
    {
        $this->travelTo(Carbon::parse('2027-12-31 12:00:00'));
        $this->batch->update([
            'starts_on' => '2026-12-01',
            'expected_ends_on' => '2027-12-01',
        ]);
        $stage = CourseStage::query()->create([
            'course_id' => $this->course->id,
            'code' => 'COURSE-SINGLE-SEMESTER',
            'name' => 'Semester 1',
            'sequence_number' => 1,
            'duration_months' => 12,
            'is_active' => true,
            'is_mandatory' => true,
            'requires_exam' => true,
        ]);

        $enrollmentId = $this->postEnrollment()
            ->assertCreated()
            ->assertJsonPath('data.enrollment.status', 'enrolled')
            ->assertJsonPath('data.initial_payment.status', 'confirmed')
            ->json('data.enrollment.id');

        $this->assertDatabaseHas('student_stage_records', [
            'enrollment_id' => $enrollmentId,
            'course_stage_id' => $stage->id,
            'status' => 'ongoing',
        ]);
        $this->getJson('/api/v1/exam-control/students?course_id='.$this->course->id)
            ->assertOk()
            ->assertJsonPath('data.0.enrollment_id', $enrollmentId)
            ->assertJsonPath('data.0.stages.0.exam_eligibility.eligible', true);
    }

    public function test_failed_initial_payment_rolls_back_the_enrollment(): void
    {
        $otherInstituteMethod = PaymentMethod::query()->create([
            'institute_id' => $this->legacyInstitute()->id,
            'code' => 'OTHER-INSTITUTE-CASH',
            'name' => 'Cash',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/students/'.$this->student->student_code.'/enrollments', [
            'enrollment_code' => 'ROLLBACK-INITIAL-PAYMENT',
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-11-20',
            ...$this->initialCashPayment($otherInstituteMethod->id),
        ])->assertUnprocessable()->assertJsonValidationErrors('payment_method_id');

        $this->assertDatabaseMissing('enrollments', ['enrollment_code' => 'ROLLBACK-INITIAL-PAYMENT']);
        $this->assertDatabaseCount('student_tuition_payments', 0);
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
        $otherCourse->branches()->attach($this->branch);

        $this->postEnrollment()->assertCreated();
        $this->postEnrollment($otherCourse, $otherBatch)->assertCreated();

        $this->assertSame(2, $this->student->enrollments()->count());
    }

    public function test_it_rejects_each_active_enrollment_status_as_a_duplicate(): void
    {
        foreach (['pending_payment', 'enrolled', 'ongoing', 'on_hold'] as $index => $status) {
            $student = $index === 0
                ? $this->student
                : $this->createStudent('STU-ENROLLMENT-RULES-ACTIVE-'.$index);
            $this->createEnrollment('ENR-RULES-ACTIVE-'.$index, $status, $student);

            $this->postEnrollment(null, null, $student)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('course_id');
        }
    }

    public function test_terminal_enrollment_statuses_allow_a_new_enrollment(): void
    {
        foreach (['completed', 'discontinued', 'cancelled', 'expired'] as $index => $status) {
            $student = $index === 0
                ? $this->student
                : $this->createStudent('STU-ENROLLMENT-RULES-TERMINAL-'.$index);
            $this->createEnrollment('ENR-RULES-TERMINAL-'.$index, $status, $student);

            $this->postEnrollment(null, null, $student)->assertCreated();
        }
    }

    public function test_an_active_enrollment_past_its_validity_deadline_allows_reenrollment(): void
    {
        $enrollment = $this->createEnrollment('EXPIRED-VALIDITY-ENROLLMENT', 'ongoing');
        $enrollment->update(['completion_deadline_on' => now()->subDay()->toDateString()]);

        $this->postEnrollment()->assertCreated();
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
        $otherInstitute = $this->legacyInstitute();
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
        $otherInstitute = $this->legacyInstitute();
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
            'admission_branch_id' => $this->branch->id,
            'full_name' => 'New Enrollment Rules Student',
            'phone_numbers' => ['01712345678'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.student.full_name', 'New Enrollment Rules Student');

        $this->assertDatabaseHas('students', [
            'student_code' => 'stu01712345678',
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

    public function test_a_batch_requires_an_explicit_course_branch_offering(): void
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
        ])->assertUnprocessable()->assertJsonValidationErrors('branch_id');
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

    public function test_retries_cannot_create_a_second_pending_enrollment(): void
    {
        $this->postEnrollment()->assertCreated();
        $this->postEnrollment()->assertUnprocessable()->assertJsonValidationErrors('course_id');
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('enrollment_histories', 2);
    }

    public function test_enrollment_management_lists_records_updates_assignment_and_deletes_safe_pending_records(): void
    {
        $enrollment = $this->createEnrollment('MANAGED-PENDING-ENROLLMENT', 'pending_payment');
        $otherBatch = $this->batch->replicate();
        $otherBatch->code = 'MANAGED-OTHER-BATCH';
        $otherBatch->save();

        $this->getJson('/api/v1/enrollments?search=MANAGED-PENDING')
            ->assertOk()
            ->assertJsonPath('data.0.enrollment_code', 'MANAGED-PENDING-ENROLLMENT')
            ->assertJsonPath('data.0.can_delete', true);

        $this->putJson('/api/v1/enrollments/'.$enrollment->id.'/assignment', [
            'course_id' => $this->course->id,
            'batch_id' => $otherBatch->id,
            'reason' => 'Move to another cohort',
        ])->assertOk()->assertJsonPath('data.batch_id', $otherBatch->id);

        // Payment-free enrollment records remain deletable after an assignment edit.
        $this->deleteJson('/api/v1/enrollments/'.$enrollment->id)->assertOk();
        $this->assertDatabaseMissing('enrollments', ['id' => $enrollment->id]);
    }

    public function test_enrollment_directory_filters_by_branch_and_exact_enrollment_code_across_branches(): void
    {
        $otherBranch = Branch::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-OTHER-BRANCH',
            'name' => 'Other Enrollment Branch',
            'phone' => '01700000998',
            'address' => 'Other branch address',
            'is_active' => true,
        ]);
        $otherBatch = $this->batch->replicate();
        $otherBatch->code = 'OTHER-BRANCH-ENROLLMENT-BATCH';
        $otherBatch->branch_id = $otherBranch->id;
        $otherBatch->save();
        $enrollment = $this->createEnrollment('OTHER-BRANCH-EXACT-ENROLLMENT', 'ongoing');
        $enrollment->update(['branch_id' => $otherBranch->id, 'batch_id' => $otherBatch->id]);

        $this->getJson('/api/v1/enrollments?branch_id='.$otherBranch->id.'&enrollment_id=OTHER-BRANCH-EXACT-ENROLLMENT')
            ->assertOk()
            ->assertJsonPath('data.0.enrollment_code', 'OTHER-BRANCH-EXACT-ENROLLMENT')
            ->assertJsonPath('data.0.branch.id', $otherBranch->id);
    }

    public function test_enrollment_directory_returns_each_requested_pagination_page(): void
    {
        for ($index = 1; $index <= 13; $index++) {
            $this->createEnrollment('PAGINATED-ENROLLMENT-'.$index, 'ongoing');
        }

        $this->getJson('/api/v1/enrollments?per_page=12&page=1')
            ->assertOk()
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('total', 13)
            ->assertJsonCount(12, 'data');

        $this->getJson('/api/v1/enrollments?per_page=12&page=2')
            ->assertOk()
            ->assertJsonPath('current_page', 2)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('total', 13)
            ->assertJsonCount(1, 'data');
    }

    public function test_enrollment_directory_shows_per_semester_exam_and_certificate_statuses(): void
    {
        $stageId = DB::table('course_stages')->insertGetId([
            'course_id' => $this->course->id,
            'code' => 'ENROLLMENT-STATUS-SEMESTER',
            'name' => 'Enrollment status semester',
            'sequence_number' => 1,
            'duration_months' => 12,
            'is_active' => true,
            'is_mandatory' => true,
            'requires_exam' => true,
            'certificate_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $enrollment = $this->createEnrollment('ENROLLMENT-ACADEMIC-STATUS', 'ongoing');

        $this->patchJson('/api/v1/exam-control/enrollments/'.$enrollment->id.'/stages/'.$stageId.'/status', [
            'status' => 'passed',
            'remarks' => 'Passed after review',
        ])->assertOk();

        $this->getJson('/api/v1/enrollments?enrollment_id=ENROLLMENT-ACADEMIC-STATUS')
            ->assertOk()
            ->assertJsonPath('data.0.academic_statuses.0.name', 'Enrollment status semester')
            ->assertJsonPath('data.0.academic_statuses.0.exam_status', 'passed')
            ->assertJsonPath('data.0.academic_statuses.0.certificate_status', 'not_issued');
    }

    public function test_enrollment_assignment_can_update_the_enrollment_date_without_changing_batch(): void
    {
        $enrollment = $this->createEnrollment('DATE-ONLY-ASSIGNMENT-UPDATE', 'ongoing');

        $this->putJson('/api/v1/enrollments/'.$enrollment->id.'/assignment', [
            'course_id' => $this->course->id,
            'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-02-15',
            'reason' => 'Correct enrollment date',
        ])->assertOk();

        $this->assertSame('2026-02-15', $enrollment->fresh()->enrollment_date->toDateString());
    }

    public function test_enrollment_management_updates_code_course_batch_date_and_status(): void
    {
        $enrollment = $this->createEnrollment('FULL-UPDATE-OLD-CODE', 'ongoing');
        $updatedCourse = Course::query()->create([
            'institute_id' => $this->institute->id,
            'code' => 'ENROLLMENT-RULES-UPDATED-COURSE',
            'name' => 'Updated Enrollment Course',
            'duration_months' => 10,
            'completion_period_months' => 14,
            'is_active' => true,
        ]);
        $updatedCourse->branches()->attach($this->branch);
        $updatedBatch = Batch::query()->create([
            'course_id' => $updatedCourse->id,
            'branch_id' => $this->branch->id,
            'code' => 'ENROLLMENT-RULES-UPDATED-BATCH',
            'name' => 'Updated Enrollment Batch',
            'starts_on' => '2027-01-01',
            'expected_ends_on' => '2027-11-01',
            'status' => 'open',
        ]);

        $this->putJson('/api/v1/enrollments/'.$enrollment->id.'/assignment', [
            'enrollment_code' => 'FULL-UPDATE-NEW-CODE',
            'course_id' => $updatedCourse->id,
            'batch_id' => $updatedBatch->id,
            'enrollment_date' => '2026-02-15',
            'reason' => 'Correct enrollment details',
        ])->assertOk();
        $this->patchJson('/api/v1/enrollments/'.$enrollment->id.'/status', [
            'status' => 'cancelled',
            'reason' => 'Administrative update',
        ])->assertOk();

        $updated = $enrollment->fresh();
        expect($updated->enrollment_code)->toBe('FULL-UPDATE-NEW-CODE')
            ->and((int) $updated->course_id)->toBe($updatedCourse->id)
            ->and((int) $updated->batch_id)->toBe($updatedBatch->id)
            ->and($updated->enrollment_date->toDateString())->toBe('2026-02-15')
            ->and($updated->getRawOriginal('status'))->toBe('cancelled');
    }

    public function test_enrollment_management_deletes_an_untouched_pending_reservation(): void
    {
        $enrollment = $this->createEnrollment('MANAGED-DELETE-ENROLLMENT', 'pending_payment');

        $this->deleteJson('/api/v1/enrollments/'.$enrollment->id)
            ->assertOk()
            ->assertJsonPath('message', 'Enrollment deleted successfully.');

        $this->assertDatabaseMissing('enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseMissing('enrollment_histories', ['enrollment_id' => $enrollment->id]);
    }

    public function test_enrollment_without_payments_can_be_deleted_even_after_academic_progress(): void
    {
        $enrollment = $this->createEnrollment('MANAGED-ACADEMIC-DELETE', 'ongoing');
        $stageId = DB::table('course_stages')->insertGetId([
            'course_id' => $this->course->id,
            'code' => 'DELETE-RULE-STAGE',
            'name' => 'Delete rule stage',
            'sequence_number' => 1,
            'duration_months' => 3,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $enrollment->stageRecords()->create([
            'course_stage_id' => $stageId,
            'batch_id' => $this->batch->id,
            'status' => 'ongoing',
        ]);

        $this->deleteJson('/api/v1/enrollments/'.$enrollment->id)->assertOk();
        $this->assertDatabaseMissing('enrollments', ['id' => $enrollment->id]);
    }

    public function test_completed_or_cancelled_history_does_not_hide_another_blocking_enrollment(): void
    {
        foreach (['pending_payment', 'enrolled', 'ongoing', 'on_hold'] as $index => $status) {
            $student = $this->createStudent('MIXED-HISTORY-'.$index);
            $this->createEnrollment('MIXED-BLOCKING-'.$index, $status, $student);
            $this->createEnrollment('MIXED-COMPLETED-'.$index, 'completed', $student);
            $this->createEnrollment('MIXED-CANCELLED-'.$index, 'cancelled', $student);

            $before = $student->enrollments()->orderBy('id')->get()->toArray();
            $this->postEnrollment(null, null, $student)->assertUnprocessable()->assertJsonValidationErrors('course_id');
            expect($student->enrollments()->orderBy('id')->get()->toArray())->toBe($before);
        }
        $this->assertDatabaseCount('enrollment_histories', 0);
        $this->assertDatabaseCount('student_tuition_payments', 0);
    }

    public function test_cancelled_and_completed_history_allows_one_new_active_enrollment(): void
    {
        $this->createEnrollment('ALLOWED-COMPLETED', 'completed');
        $this->createEnrollment('ALLOWED-CANCELLED', 'cancelled');
        $history = $this->student->enrollments()->orderBy('id')->get()->toArray();
        $newId = $this->postEnrollment()->assertCreated()->json('data.enrollment.id');
        $this->postEnrollment()->assertUnprocessable()->assertJsonValidationErrors('course_id');
        expect($this->student->enrollments()->whereKeyNot($newId)->orderBy('id')->get()->toArray())->toBe($history);
        $this->assertDatabaseCount('enrollments', 3);
        $this->assertDatabaseCount('enrollment_histories', 2);
    }

    public function test_changing_batches_cannot_bypass_any_blocking_status(): void
    {
        $otherBatch = $this->batch->replicate();
        $otherBatch->code = 'ALL-STATUSES-OTHER-BATCH';
        $otherBatch->save();
        foreach (['pending_payment', 'enrolled', 'ongoing', 'on_hold'] as $index => $status) {
            $student = $this->createStudent('CROSS-BATCH-STATUS-'.$index);
            $this->createEnrollment('CROSS-BATCH-ENROLLMENT-'.$index, $status, $student);
            $this->postEnrollment(null, $otherBatch, $student)->assertUnprocessable()->assertJsonValidationErrors('course_id');
            expect($student->enrollments()->count())->toBe(1);
        }
    }

    public function test_pending_reservations_consume_capacity_and_cannot_be_removed_by_lowering_capacity(): void
    {
        $this->batch->update(['capacity' => 1]);
        $this->postEnrollment()->assertCreated();
        $this->postEnrollment(null, null, $this->createStudent('SEAT-SECOND'))
            ->assertUnprocessable()->assertJsonValidationErrors('batch_id');
        $this->batch->update(['capacity' => 2]);
        $this->postEnrollment(null, null, $this->createStudent('SEAT-THIRD'))->assertCreated();
        $this->putJson('/api/v1/academy-catalog/batches/'.$this->batch->id, ['capacity' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('capacity');
    }

    public function test_duplicate_check_spans_batches_and_does_not_trust_the_active_flag(): void
    {
        $this->postEnrollment()->assertCreated();
        $other = $this->batch->replicate();
        $other->code = 'DUPLICATE-OTHER-BATCH';
        $other->save();
        $this->student->enrollments()->firstOrFail()->update(['is_active' => false]);
        $this->postEnrollment(null, $other)->assertUnprocessable()->assertJsonValidationErrors('course_id');
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_status_changes_cannot_reset_the_initial_payment_state(): void
    {
        $id = $this->postEnrollment()->assertCreated()->json('data.enrollment.id');
        $this->patchJson('/api/v1/enrollments/'.$id.'/status', ['status' => 'cancelled'])->assertOk();
        $this->patchJson('/api/v1/enrollments/'.$id.'/status', ['status' => 'pending_payment'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_reactivation_cannot_bypass_a_new_pending_enrollment(): void
    {
        $this->createEnrollment('OLD-CANCELLED', 'cancelled');
        $old = $this->student->enrollments()->firstOrFail();
        $this->postEnrollment()->assertCreated();
        $this->patchJson('/api/v1/enrollments/'.$old->id.'/status', ['status' => 'enrolled'])
            ->assertUnprocessable()->assertJsonValidationErrors('course_id');
        expect($old->fresh()->getRawOriginal('status'))->toBe('cancelled');
    }

    public function test_suspended_students_cannot_be_activated(): void
    {
        $this->createEnrollment('SUSPENDED-ACTIVATION', 'pending_payment');
        $id = $this->student->enrollments()->firstOrFail()->id;
        $this->student->update(['status' => 'suspended']);
        $this->patchJson('/api/v1/enrollments/'.$id.'/status', ['status' => 'enrolled'])
            ->assertUnprocessable()->assertJsonValidationErrors('student');
    }

    public function test_completed_history_cannot_be_reopened(): void
    {
        $this->createEnrollment('COMPLETED-HISTORY', 'completed');
        $old = $this->student->enrollments()->firstOrFail();
        $this->patchJson('/api/v1/enrollments/'.$old->id.'/status', ['status' => 'enrolled'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_creation_and_mutation_require_authentication_and_branch_ownership(): void
    {
        $id = $this->postEnrollment()->assertCreated()->json('data.enrollment.id');
        auth()->logout();
        $this->postEnrollment()->assertUnauthorized();
        $this->patchJson('/api/v1/enrollments/'.$id.'/status', ['status' => 'cancelled'])->assertUnauthorized();
        $this->actingAs(User::query()->create([
            'name' => 'Unassigned Operator', 'email' => 'unassigned-enrollment@example.test',
            'password' => 'password', 'is_active' => true, 'is_super_admin' => false,
        ]));
        $this->postEnrollment()->assertForbidden();
        $this->patchJson('/api/v1/enrollments/'.$id.'/status', ['status' => 'cancelled'])->assertNotFound();
    }

    public function test_enrollment_uses_the_student_admission_branch_even_for_super_admin(): void
    {
        $otherBranch = $this->branch->replicate();
        $otherBranch->code = 'DIFFERENT-ADMISSION-BRANCH';
        $otherBranch->save();
        $this->course->branches()->attach($otherBranch);
        $otherBatch = $this->batch->replicate();
        $otherBatch->fill(['code' => 'DIFFERENT-BRANCH-BATCH', 'branch_id' => $otherBranch->id])->save();
        $this->postEnrollment(null, $otherBatch)->assertUnprocessable()->assertJsonValidationErrors('batch_id');
    }

    public function test_a_full_discount_cannot_create_an_enrollment_that_requires_a_positive_initial_payment(): void
    {
        $this->postJson('/api/v1/students/'.$this->student->student_code.'/enrollments', [
            'enrollment_code' => 'FULL-DISCOUNT-ENR',
            'course_id' => $this->course->id, 'batch_id' => $this->batch->id,
            'enrollment_date' => '2026-11-20', 'tuition_waiver_amount' => '1000.00',
            ...$this->initialCashPayment(),
        ])->assertUnprocessable()->assertJsonValidationErrors('tuition_waiver_amount');
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_enrollment_cannot_precede_admission(): void
    {
        $this->student->update(['admission_date' => '2026-11-21']);
        $this->postEnrollment()->assertUnprocessable()->assertJsonValidationErrors('enrollment_date');
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_transfer_counts_pending_reservations_at_the_destination(): void
    {
        $this->createEnrollment('TRANSFER-SOURCE', 'enrolled');
        $source = $this->student->enrollments()->firstOrFail();
        $destination = $this->batch->replicate();
        $destination->fill(['code' => 'FULL-DESTINATION', 'capacity' => 1])->save();
        $otherStudent = $this->createStudent('TRANSFER-RESERVATION');
        $this->createEnrollment('RESERVED-DESTINATION', 'pending_payment', $otherStudent);
        $otherStudent->enrollments()->firstOrFail()->update(['batch_id' => $destination->id]);
        $this->patchJson('/api/v1/enrollments/'.$source->id.'/batch', ['batch_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors('batch_id');
        expect($source->fresh()->batch_id)->toBe($this->batch->id);
    }

    public function test_reactivation_counts_pending_seats_owned_by_other_students(): void
    {
        $this->batch->update(['capacity' => 1]);
        $this->createEnrollment('REACTIVATE-OLD', 'cancelled');
        $old = $this->student->enrollments()->firstOrFail();
        $this->postEnrollment(null, null, $this->createStudent('RESERVED-OTHER-STUDENT'))->assertCreated();
        $this->patchJson('/api/v1/enrollments/'.$old->id.'/status', ['status' => 'enrolled'])
            ->assertUnprocessable()->assertJsonValidationErrors('batch_id');
        expect($old->fresh()->getRawOriginal('status'))->toBe('cancelled');
    }

    public function test_reassignment_cannot_bypass_a_pending_enrollment_in_another_course(): void
    {
        $this->createEnrollment('REASSIGN-SOURCE', 'enrolled');
        $source = $this->student->enrollments()->firstOrFail();
        $otherCourse = $this->course->replicate();
        $otherCourse->code = 'REASSIGN-TARGET-COURSE';
        $otherCourse->save();
        $otherCourse->branches()->attach($this->branch);
        $otherBatch = $this->batch->replicate();
        $otherBatch->fill(['code' => 'REASSIGN-TARGET-BATCH', 'course_id' => $otherCourse->id])->save();
        $this->createEnrollment('REASSIGN-PENDING', 'pending_payment');
        $this->student->enrollments()->where('enrollment_code', 'REASSIGN-PENDING')->firstOrFail()
            ->update(['course_id' => $otherCourse->id, 'batch_id' => $otherBatch->id]);
        $this->putJson('/api/v1/enrollments/'.$source->id.'/assignment', [
            'course_id' => $otherCourse->id, 'batch_id' => $otherBatch->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('course_id');
        expect($source->fresh()->course_id)->toBe($this->course->id);
    }

    /** Reproduce a legacy cross-institute record only inside the isolated test database. */
    private function legacyInstitute(): Institute
    {
        DB::statement('DROP INDEX institutes_singleton_row_unique');
        $id = DB::table('institutes')->insertGetId([
            'code' => 'ENROLLMENT-RULES-OTHER-INSTITUTE', 'name' => 'Legacy Institute',
            'phone' => '01700000033', 'email' => 'legacy-institute@example.test', 'address' => 'Legacy address',
        ]);

        return Institute::query()->findOrFail($id);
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
                'enrollment_code' => 'MANUAL-ENR-'.strtoupper(Str::random(10)),
                'course_id' => ($course ?? $this->course)->id,
                'batch_id' => ($batch ?? $this->batch)->id,
                'enrollment_date' => '2026-11-20',
                ...$this->initialCashPayment(),
            ],
        );
    }

    /** Build valid cash details so API enrollment scenarios exercise the atomic workflow. */
    private function initialCashPayment(?int $paymentMethodId = null): array
    {
        return [
            'amount' => '100.00',
            'paid_at' => now()->toDateTimeString(),
            'payment_method_id' => $paymentMethodId ?? $this->cashMethod->id,
            'idempotency_key' => 'INITIAL-'.strtoupper(Str::random(12)),
        ];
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
    ): Enrollment {
        return ($student ?? $this->student)->enrollments()->create([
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
