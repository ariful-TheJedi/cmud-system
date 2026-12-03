<?php

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Finance\PaymentMethod;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('snapshots the approved course fee and immediately approved enrollment adjustment', function (): void {
    $institute = Institute::query()->create([
        'code' => 'FEE-ADJUSTMENT-INSTITUTE',
        'name' => 'Fee Adjustment Institute',
        'phone' => '01700000201',
        'email' => 'fee-adjustment@example.test',
        'address' => 'Test address',
        'is_active' => true,
    ]);
    $branch = Branch::query()->create([
        'institute_id' => $institute->id,
        'code' => 'FEE-ADJUSTMENT-BRANCH',
        'name' => 'Fee Adjustment Branch',
        'phone' => '01700000202',
        'address' => 'Test branch address',
        'is_active' => true,
    ]);
    $course = Course::query()->create([
        'institute_id' => $institute->id,
        'code' => 'FEE-ADJUSTMENT-COURSE',
        'name' => 'Fee Adjustment Course',
        'duration_months' => 12,
        'completion_period_months' => 15,
        'is_active' => true,
        'is_available_for_enrollment' => true,
    ]);
    $batch = Batch::query()->create([
        'course_id' => $course->id,
        'branch_id' => $branch->id,
        'code' => 'FEE-ADJUSTMENT-BATCH',
        'name' => 'Fee Adjustment Batch',
        'starts_on' => '2026-12-01',
        'expected_ends_on' => '2027-12-01',
        'status' => 'open',
    ]);
    $user = User::query()->create([
        'name' => 'Fee Approver',
        'email' => 'fee-approver@example.test',
        'password' => 'test-password',
        'is_active' => true,
        'is_super_admin' => true,
    ]);
    $student = Student::query()->create([
        'institute_id' => $institute->id,
        'admission_branch_id' => $branch->id,
        'student_code' => 'STU-FEE-ADJUSTMENT-001',
        'admission_date' => '2026-11-28',
        'full_name' => 'Fee Adjustment Student',
        'phone' => '01700000203',
        'phone_numbers' => ['01700000203'],
        'status' => 'active',
    ]);
    $defaultPrice = CoursePriceVersion::query()->create([
        'course_id' => $course->id,
        'branch_id' => null,
        'version_number' => 1,
        'amount' => '12000.00',
        'effective_from' => '2025-01-01',
        'status' => 'approved',
        'approved_by' => $user->id,
        'approved_at' => now(),
    ]);
    CoursePriceVersion::query()->create([
        'course_id' => $course->id,
        'branch_id' => $branch->id,
        'version_number' => 2,
        'amount' => '10000.00',
        'effective_from' => '2025-01-01',
        'status' => 'approved',
        'approved_by' => $user->id,
        'approved_at' => now(),
    ]);

    $course->branches()->attach($branch);
    $cashMethod = PaymentMethod::query()->create([
        'institute_id' => $institute->id,
        'code' => 'FEE-ADJUSTMENT-CASH',
        'name' => 'Cash',
        'is_active' => true,
    ]);
    $this->actingAs($user)->postJson('/api/v1/students/'.$student->student_code.'/enrollments', [
        'enrollment_code' => 'MANUAL-FEE-ENR-001',
        'course_id' => $course->id,
        'batch_id' => $batch->id,
        'enrollment_date' => '2026-11-28',
        'tuition_waiver_amount' => '1250.00',
        'amount' => '100.00',
        'paid_at' => now()->toDateTimeString(),
        'payment_method_id' => $cashMethod->id,
    ])->assertCreated();

    $enrollment = Enrollment::query()->where('student_id', $student->id)->firstOrFail();
    expect($enrollment->course_price_version_id)->not->toBe($defaultPrice->id)
        ->and($enrollment->tuition_original_amount)->toBe('10000.00')
        ->and($enrollment->tuition_waiver_amount)->toBe('1250.00')
        ->and($enrollment->tuition_waiver_reason)->toBeNull()
        ->and($enrollment->tuition_waiver_approved_by)->toBe($user->id)
        ->and($enrollment->tuition_waiver_approved_at)->not->toBeNull();

    $this->getJson('/api/v1/enrollments/'.$enrollment->id.'/financial-summary')
        ->assertOk()
        ->assertJsonPath('data.total_course_fee', '10000.00')
        ->assertJsonPath('data.approved_waiver', '1250.00')
        ->assertJsonPath('data.payable_fee', '8750.00');

    $cash = \App\Models\Finance\PaymentMethod::query()->create([
        'institute_id' => $institute->id, 'code' => 'ADJUSTMENT-CASH', 'name' => 'Cash', 'is_active' => true,
    ]);
    foreach (['8750.01', '10000.00'] as $amount) {
        $this->postJson('/api/v1/student-payments/tuition', [
            'student_id' => $student->student_code, 'enrollment_id' => $enrollment->id,
            'amount' => $amount, 'payment_method_id' => $cash->id, 'paid_at' => now()->toDateString(),
            'idempotency_key' => 'ADJUSTMENT-OVERPAY-'.$amount,
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');
    }
    $this->assertDatabaseCount('student_tuition_payments', 1);
    expect($enrollment->fresh()->getRawOriginal('status'))->toBe('enrolled');

    $this->postJson('/academy/students/admissions', [
        'student_code' => 'STU-FEE-ADMISSION-001',
        'admission_branch_id' => $branch->id,
        'admission_date' => '2026-11-28',
        'full_name' => 'Fee Adjustment Admission Student',
        'phone_numbers' => ['01700000204'],
    ])->assertCreated()->assertJsonStructure(['data' => ['student']]);

    $this->assertDatabaseHas('students', ['student_code' => 'stu01700000204']);
    $this->assertDatabaseCount('enrollments', 1);
});
