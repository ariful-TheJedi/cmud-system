<?php

use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Finance\PaymentMethod;
use App\Models\Finance\StudentTuitionPayment;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\Permission;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EnrollmentTuition;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Build an issued tuition enrollment with a branch-authorized cashier. */
function tuitionPaymentContext(array $overrides = []): array
{
    $institute = Institute::query()->create(['code' => 'TUI-'.fake()->unique()->numerify('####'), 'name' => 'Tuition Payment Institute', 'phone' => '01700000021', 'email' => fake()->unique()->safeEmail(), 'address' => 'Tuition institute address', 'is_active' => true]);
    $branch = Branch::query()->create(['institute_id' => $institute->id, 'code' => 'TBR-'.fake()->unique()->numerify('####'), 'name' => 'Tuition Branch', 'phone' => '01700000023', 'address' => 'Tuition branch address', 'is_active' => true]);
    $student = Student::factory()->create(['institute_id' => $institute->id, 'admission_branch_id' => $branch->id]);
    $course = Course::query()->create(['institute_id' => $institute->id, 'code' => 'TC-'.fake()->unique()->numerify('####'), 'name' => 'Tuition Course', 'duration_months' => 12, 'completion_period_months' => 15, 'is_active' => true, 'status' => 'active', 'is_available_for_enrollment' => true]);
    $enrollment = Enrollment::query()->create(['enrollment_code' => 'TEN-'.fake()->unique()->numerify('####'), 'student_id' => $student->id, 'course_id' => $course->id, 'branch_id' => $branch->id, 'enrollment_date' => now()->toDateString(), 'expected_completion_on' => now()->addYear()->toDateString(), 'completion_deadline_on' => now()->addMonths(15)->toDateString(), 'status' => 'ongoing', 'is_active' => true]);
    EnrollmentTuition::set(array_replace(['enrollment_id' => $enrollment->id, 'tuition_number' => 'TT-'.fake()->unique()->numerify('####'), 'original_amount' => '1000.00', 'waiver_amount' => '0.00', 'issued_on' => now()->toDateString(), 'status' => 'issued'], $overrides));
    $user = User::query()->create(['name' => 'Tuition Cashier', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'branch_id' => $branch->id]);
    $user->branches()->sync([$branch->id]);
    $user->permissions()->sync(collect(['finance.student_payments.view', 'finance.student_tuition_payments.create'])->map(fn (string $name): int => Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $name])->id));
    $cash = PaymentMethod::query()->create(['institute_id' => $institute->id, 'code' => 'TUI-CASH-'.fake()->unique()->numerify('####'), 'name' => 'Cash', 'is_active' => true]);

    return compact('institute', 'branch', 'student', 'course', 'enrollment', 'user', 'cash');
}

function tuitionPaymentPayload(array $fixture, array $overrides = []): array
{
    return array_replace([
        'student_id' => $fixture['student']->student_code,
        'enrollment_id' => $fixture['enrollment']->id,
        'amount' => '250.00',
        'paid_at' => now()->toDateTimeString(),
        'payment_method_id' => $fixture['cash']->id,
        'idempotency_key' => (string) fake()->uuid(),
    ], $overrides);
}

it('records confirmed cash tuition receipts and replays the original receipt key', function (): void {
    $fixture = tuitionPaymentContext();
    $payload = tuitionPaymentPayload($fixture, ['idempotency_key' => 'tuition-api-cash-001']);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', $payload)
        ->assertCreated()->assertJsonPath('data.amount', '250.00')->assertJsonPath('data.status', 'confirmed');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', $payload)
        ->assertOk()->assertJsonPath('data.idempotent_replay', true);

    expect(StudentTuitionPayment::query()->count())->toBe(1);
});

it('keeps tuition collection inside the assigned branch and allows a super admin', function (): void {
    $fixture = tuitionPaymentContext();
    $otherBranch = Branch::query()->create(['institute_id' => $fixture['institute']->id, 'code' => 'TUI-OTHER-'.fake()->unique()->numerify('####'), 'name' => 'Other Tuition Branch', 'phone' => '01700000024', 'address' => 'Other branch address', 'is_active' => true]);
    $otherUser = User::query()->create(['name' => 'Other Branch Cashier', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'branch_id' => $otherBranch->id]);
    $otherUser->branches()->sync([$otherBranch->id]);
    $otherUser->permissions()->sync(collect(['finance.student_payments.view', 'finance.student_tuition_payments.create'])->map(fn (string $name): int => Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $name])->id));

    $this->actingAs($otherUser)->getJson('/api/v1/students/search?student_id='.$fixture['student']->student_code)->assertNotFound();
    $this->actingAs($otherUser)->postJson('/api/v1/student-payments/tuition', tuitionPaymentPayload($fixture))->assertUnprocessable()->assertJsonValidationErrors('student_id');

    $superUser = User::query()->create(['name' => 'Finance Superuser', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'is_super_admin' => true]);
    $this->actingAs($superUser)->postJson('/api/v1/student-payments/tuition', tuitionPaymentPayload($fixture, ['idempotency_key' => 'tuition-api-super-001']))->assertCreated();
    expect(StudentTuitionPayment::query()->count())->toBe(1);
});

it('rejects overpayment and cancelled tuition without inserting a receipt', function (): void {
    $fixture = tuitionPaymentContext();
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', tuitionPaymentPayload($fixture, ['amount' => '1000.01']))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');

    $fixture['enrollment']->update(['tuition_status' => 'cancelled']);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', tuitionPaymentPayload($fixture, ['amount' => '10.00']))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    expect(StudentTuitionPayment::query()->count())->toBe(0);
});

it('returns active payment methods with billing enrollment choices', function (): void {
    $fixture = tuitionPaymentContext();
    $this->getJson('/api/v1/students/search?student_id='.$fixture['student']->student_code)->assertUnauthorized();

    $this->actingAs($fixture['user'])->getJson('/api/v1/students/search?student_id='.$fixture['student']->student_code)
        ->assertOk()->assertJsonPath('data.enrollments.0.id', $fixture['enrollment']->id)
        ->assertJsonPath('data.enrollments.0.payment_methods.0.id', $fixture['cash']->id);
});

it('requires the matching institute cash or mobile payment method', function (): void {
    $fixture = tuitionPaymentContext();
    $unsupported = PaymentMethod::query()->create(['institute_id' => $fixture['institute']->id, 'code' => 'TUI-BANK-'.fake()->unique()->numerify('####'), 'name' => 'Bank Transfer', 'requires_transaction_reference' => true, 'is_active' => true]);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', tuitionPaymentPayload($fixture, ['payment_method_id' => $unsupported->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('payment_method_id');

    $mobile = PaymentMethod::query()->create(['institute_id' => $fixture['institute']->id, 'code' => 'TUI-MOBILE-'.fake()->unique()->numerify('####'), 'name' => 'Mobile Banking', 'requires_transaction_reference' => true, 'requires_sender_phone' => true, 'is_active' => true]);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', tuitionPaymentPayload($fixture, ['payment_method_id' => $mobile->id, 'idempotency_key' => 'tuition-mobile-no-phone', 'transaction_reference' => 'MOBILE-REF-001']))
        ->assertUnprocessable()->assertJsonValidationErrors(['payer_phone']);
    expect(StudentTuitionPayment::query()->count())->toBe(0);
});
