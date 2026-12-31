<?php

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Finance\FinancialAccount;
use App\Models\Finance\PaymentMethod;
use App\Models\Finance\StudentExpense;
use App\Models\Finance\StudentExpensePayment;
use App\Models\Finance\StudentExpensePriceVersion;
use App\Models\Finance\StudentExpenseType;
use App\Models\Finance\StudentTuitionPayment;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\Permission;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EnrollmentTuition;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Build an isolated student billing setup for the current payment API. */
function enrollmentBillingFixture(): array
{
    $institute = Institute::query()->create(['code' => 'EBI-'.fake()->unique()->numerify('####'), 'name' => 'Enrollment Billing Institute', 'phone' => '01700000031', 'email' => fake()->unique()->safeEmail(), 'address' => 'Test address', 'is_active' => true]);
    $branch = Branch::query()->create(['institute_id' => $institute->id, 'code' => 'EBB-'.fake()->unique()->numerify('####'), 'name' => 'Enrollment Billing Branch', 'phone' => '01700000032', 'address' => 'Branch address', 'is_active' => true]);
    $student = Student::factory()->create(['institute_id' => $institute->id, 'admission_branch_id' => $branch->id, 'student_code' => 'EB-STU-'.fake()->unique()->numerify('####')]);
    $course = Course::query()->create(['institute_id' => $institute->id, 'code' => 'EB-C-'.fake()->unique()->numerify('####'), 'name' => 'Enrollment Billing Course', 'duration_months' => 12, 'completion_period_months' => 15, 'is_active' => true, 'status' => 'active', 'is_available_for_enrollment' => true]);
    $enrollment = Enrollment::query()->create(['enrollment_code' => 'EB-ENR-'.fake()->unique()->numerify('####'), 'student_id' => $student->id, 'course_id' => $course->id, 'branch_id' => $branch->id, 'enrollment_date' => now()->toDateString(), 'expected_completion_on' => now()->addYear()->toDateString(), 'completion_deadline_on' => now()->addMonths(15)->toDateString(), 'status' => 'ongoing', 'is_active' => true]);
    EnrollmentTuition::set(['enrollment_id' => $enrollment->id, 'tuition_number' => 'EB-TUI-'.fake()->unique()->numerify('####'), 'original_amount' => '1000.00', 'waiver_amount' => '0.00', 'issued_on' => now()->toDateString(), 'status' => 'issued']);
    $user = User::query()->create(['name' => 'Enrollment Cashier', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'branch_id' => $branch->id]);
    $user->branches()->sync([$branch->id]);
    $user->permissions()->sync(collect(['finance.student_payments.view', 'finance.student_tuition_payments.create', 'finance.student_other_payments.create'])->map(fn (string $name): int => Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $name])->id));
    $method = PaymentMethod::query()->create(['institute_id' => $institute->id, 'code' => 'EB-CASH-'.fake()->unique()->numerify('####'), 'name' => 'Cash', 'is_active' => true]);
    $account = FinancialAccount::query()->create(['institute_id' => $institute->id, 'branch_id' => $branch->id, 'code' => 'EB-ACC-'.fake()->unique()->numerify('####'), 'name' => 'Branch Cash Drawer', 'account_type' => 'cash', 'currency_code' => 'BDT', 'opening_balance' => '0.00', 'opening_balance_as_of' => now(), 'is_active' => true]);
    $expenseType = StudentExpenseType::query()->forceCreate(['institute_id' => $institute->id, 'code' => 'EB-EX-'.fake()->unique()->numerify('####'), 'name' => 'Examination Fee', 'is_active' => true]);
    $price = StudentExpensePriceVersion::query()->create(['student_expense_type_id' => $expenseType->id, 'branch_id' => $branch->id, 'course_id' => $course->id, 'course_stage_id' => null, 'version_number' => 1, 'amount' => '200.00', 'effective_from' => '2020-01-01', 'status' => 'approved']);

    return compact('institute', 'branch', 'student', 'course', 'enrollment', 'user', 'method', 'account', 'expenseType', 'price');
}

function enrollmentBillingPaymentPayload(array $fixture, array $overrides = []): array
{
    return array_replace([
        'student_id' => $fixture['student']->student_code,
        'enrollment_id' => $fixture['enrollment']->id,
        'amount' => '100.00',
        'paid_at' => now()->toDateTimeString(),
        'payment_method_id' => $fixture['method']->id,
        'idempotency_key' => (string) fake()->uuid(),
    ], $overrides);
}

it('searches by student ID and returns branch-visible enrollments and billing choices', function (): void {
    $fixture = enrollmentBillingFixture();

    $this->actingAs($fixture['user'])->getJson('/api/v1/students/search?student_id='.$fixture['student']->student_code)
        ->assertOk()->assertJsonPath('data.student.student_code', $fixture['student']->student_code)
        ->assertJsonPath('data.enrollments.0.id', $fixture['enrollment']->id)
        ->assertJsonPath('data.enrollments.0.payment_methods.0.id', $fixture['method']->id)
        ->assertJsonPath('data.enrollments.0.expense_items.0.price.id', $fixture['price']->id);

    $this->actingAs($fixture['user'])->getJson('/api/v1/students/search?student_id='.$fixture['student']->phone)
        ->assertOk()->assertJsonPath('data.student.phone', $fixture['student']->phone);
});

it('lists payment records separately and paginates the branch-scoped register', function (): void {
    $fixture = enrollmentBillingFixture();
    $this->getJson('/api/v1/student-payments')->assertUnauthorized();
    $this->actingAs($fixture['user'])->getJson('/api/v1/student-payments?per_page=1')
        ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.per_page', 1);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', enrollmentBillingPaymentPayload($fixture, ['amount' => '125.00', 'idempotency_key' => 'enrollment-register-1']))->assertCreated();
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', enrollmentBillingPaymentPayload($fixture, ['amount' => '175.00', 'idempotency_key' => 'enrollment-register-2']))->assertCreated();

    $this->actingAs($fixture['user'])->getJson('/api/v1/student-payments?search='.$fixture['student']->student_code)
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('data.0.amount', '175')->assertJsonPath('data.0.student.student_code', $fixture['student']->student_code);
});

it('filters register payments by student and payment date', function (): void {
    $fixture = enrollmentBillingFixture();
    $batch = Batch::query()->create(['course_id' => $fixture['course']->id, 'branch_id' => $fixture['branch']->id, 'code' => 'EB-FILTER-'.fake()->unique()->numerify('####'), 'name' => 'Morning Batch', 'starts_on' => now()->toDateString(), 'expected_ends_on' => now()->addYear()->toDateString(), 'status' => 'active']);
    $fixture['enrollment']->update(['batch_id' => $batch->id]);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', enrollmentBillingPaymentPayload($fixture))->assertCreated();

    $this->actingAs($fixture['user'])->getJson('/api/v1/student-payments?search='.$fixture['student']->student_code.'&date='.now()->toDateString())
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.enrollment.enrollment_code', $fixture['enrollment']->enrollment_code);
    $this->actingAs($fixture['user'])->getJson('/api/v1/student-payments?search=not-a-student')
        ->assertOk()->assertJsonCount(0, 'data');
});

it('records partial tuition payments and enforces receipt idempotency and the remaining balance', function (): void {
    $fixture = enrollmentBillingFixture();
    $firstPayload = enrollmentBillingPaymentPayload($fixture, ['amount' => '400.00', 'idempotency_key' => 'tuition-installment-1']);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', $firstPayload)
        ->assertCreated()->assertJsonPath('data.amount', '400.00');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', $firstPayload)
        ->assertOk()->assertJsonPath('data.idempotent_replay', true);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', enrollmentBillingPaymentPayload($fixture, ['amount' => '600.00', 'idempotency_key' => 'tuition-installment-2']))->assertCreated();
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', enrollmentBillingPaymentPayload($fixture, ['amount' => '0.01', 'idempotency_key' => 'tuition-installment-3']))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');

    expect(StudentTuitionPayment::query()->count())->toBe(2);
});

it('creates an other bill and payment atomically and replays the same receipt key', function (): void {
    $fixture = enrollmentBillingFixture();
    $payload = enrollmentBillingPaymentPayload($fixture, ['student_expense_type_id' => $fixture['expenseType']->id, 'amount' => '125.00', 'idempotency_key' => 'other-bill-atomic-1']);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/other-expenses', $payload)
        ->assertCreated()->assertJsonPath('data.bill.payable_amount', '200.00')->assertJsonPath('data.payment.amount', '125.00');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/other-expenses', $payload)
        ->assertOk()->assertJsonPath('data.idempotent_replay', true);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/other-expenses', enrollmentBillingPaymentPayload($fixture, ['student_expense_type_id' => $fixture['expenseType']->id, 'amount' => '200.01', 'idempotency_key' => 'other-bill-overpay']))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');

    expect(StudentExpense::query()->count())->toBe(1)->and(StudentExpensePayment::query()->count())->toBe(1);
});

it('keeps another branch from searching or paying a student enrollment', function (): void {
    $fixture = enrollmentBillingFixture();
    $otherBranch = Branch::query()->create(['institute_id' => $fixture['institute']->id, 'code' => 'EBX-'.fake()->unique()->numerify('####'), 'name' => 'Other Branch', 'phone' => '01700000033', 'address' => 'Other address', 'is_active' => true]);
    $otherUser = User::query()->create(['name' => 'Other Branch User', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'branch_id' => $otherBranch->id]);
    $otherUser->branches()->sync([$otherBranch->id]);
    $otherUser->permissions()->sync(collect(['finance.student_payments.view', 'finance.student_tuition_payments.create'])->map(fn (string $name): int => Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['label' => $name])->id));

    $this->actingAs($otherUser)->getJson('/api/v1/students/search?student_id='.$fixture['student']->student_code)->assertNotFound();
    $this->actingAs($otherUser)->postJson('/api/v1/student-payments/tuition', enrollmentBillingPaymentPayload($fixture))
        ->assertUnprocessable()->assertJsonValidationErrors('student_id');
    expect(StudentTuitionPayment::query()->count())->toBe(0);
});

it('requires a branch assignment for billing routes and keeps the super-admin exception', function (): void {
    $unassignedUser = User::query()->create(['name' => 'Unassigned Billing User', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'branch_id' => null]);
    $this->actingAs($unassignedUser)->getJson('/api/v1/student-payments')->assertForbidden();
    $this->actingAs($unassignedUser)->get('/billings/student-bill')->assertForbidden();
    $this->actingAs($unassignedUser)->getJson('/api/v1/institute-bills')->assertForbidden();

    $superAdmin = User::query()->create(['name' => 'Billing Super Admin', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'is_super_admin' => true, 'branch_id' => null]);
    $this->actingAs($superAdmin)->getJson('/api/v1/student-payments')->assertOk();
    $this->actingAs($superAdmin)->get('/billings/student-bill')->assertOk();
});

it('rejects payment methods that student billing does not support', function (): void {
    $fixture = enrollmentBillingFixture();
    $unsupportedMethod = PaymentMethod::query()->create(['institute_id' => $fixture['institute']->id, 'code' => 'EB-CARD-'.fake()->unique()->numerify('####'), 'name' => 'Credit Card', 'is_active' => true]);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', enrollmentBillingPaymentPayload($fixture, ['payment_method_id' => $unsupportedMethod->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('payment_method_id');
    expect(StudentTuitionPayment::query()->count())->toBe(0);
});
