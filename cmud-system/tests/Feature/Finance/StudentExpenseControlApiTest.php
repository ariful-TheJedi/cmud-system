<?php

use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
use App\Models\Finance\PaymentMethod;
use App\Models\Finance\StudentExpense;
use App\Models\Finance\StudentExpensePriceVersion;
use App\Models\Finance\StudentExpenseType;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use App\Modules\Finance\Services\StudentFinance\StudentPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EnrollmentTuition;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    // All catalog and billing verification must remain in a disposable test database.
    expect(config('database.default'))->toBe('sqlite');
    expect(config('database.connections.sqlite.database'))->toBe(':memory:');
    $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00', 'Asia/Dhaka'));
    $this->operator = User::query()->create(['name' => 'Catalog Operator', 'email' => 'expense-control@example.invalid', 'password' => 'password', 'is_active' => true, 'is_super_admin' => true]);
});

function expenseControlPayload(array $overrides = []): array
{
    return array_replace(['name' => 'Certificate fee', 'description' => 'Certificate preparation',
        'is_active' => true, 'amount' => '500.00', 'effective_from' => '2026-12-03', 'effective_to' => null,
        'status' => 'approved', 'notes' => 'Initial price'], $overrides);
}

function expenseControlCreate($test, array $overrides = []): int
{
    return $test->actingAs($test->operator)->postJson('/api/v1/academic-expenses', expenseControlPayload($overrides))
        ->assertCreated()->json('data.id');
}

it('requires authentication for all catalog endpoints', function (): void {
    $this->getJson('/api/v1/academic-expenses')->assertUnauthorized();
    $this->postJson('/api/v1/academic-expenses', expenseControlPayload())->assertUnauthorized();
    $this->putJson('/api/v1/academic-expenses/1', expenseControlPayload())->assertUnauthorized();
    $this->postJson('/api/v1/academic-expenses/1/prices', [])->assertUnauthorized();
    $this->putJson('/api/v1/academic-expenses/1/prices/1', [])->assertUnauthorized();
    $this->postJson('/api/v1/academic-expenses/1/prices/1/approve')->assertUnauthorized();
});

it('starts with an empty real catalog and creates an item with its approved initial price', function (): void {
    $this->actingAs($this->operator)->getJson('/api/v1/academic-expenses')->assertOk()->assertExactJson(['data' => []]);
    $id = expenseControlCreate($this, ['name' => ' Certificate fee ']);
    $this->getJson('/api/v1/academic-expenses')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'stuexp0001')->assertJsonPath('data.0.name', 'Certificate fee')
        ->assertJsonPath('data.0.price_versions.0.amount', '500.00')
        ->assertJsonPath('data.0.price_versions.0.approved_by', 'Catalog Operator');
    $this->assertDatabaseHas('student_expense_types', ['id' => $id, 'institute_id' => null]);
    $this->assertDatabaseHas('student_expense_price_versions', ['student_expense_type_id' => $id,
        'branch_id' => null, 'course_id' => null, 'course_stage_id' => null, 'version_number' => 1,
        'status' => 'approved', 'approved_by' => $this->operator->id]);
});

it('generates consecutive four digit codes without client input', function (): void {
    $first = expenseControlCreate($this);
    $second = expenseControlCreate($this);
    $this->assertDatabaseHas('student_expense_types', ['id' => $first, 'code' => 'stuexp0001']);
    $this->assertDatabaseHas('student_expense_types', ['id' => $second, 'code' => 'stuexp0002']);
    $this->assertDatabaseCount('student_expense_price_versions', 2);
});

it('continues after existing serials and ignores legacy and malformed codes', function (): void {
    foreach (['STUEXP0012', 'DEV-EXP-CERT', 'stuexpABCD', 'stuexp10000'] as $code) {
        StudentExpenseType::query()->create(['code' => $code, 'name' => 'Existing expense', 'is_active' => true]);
    }
    $id = expenseControlCreate($this);
    $this->assertDatabaseHas('student_expense_types', ['id' => $id, 'code' => 'stuexp0013']);
});

it('preserves an existing code on edits and refuses client attempts to change it', function (): void {
    $item = StudentExpenseType::query()->create(['code' => 'DEV-EXP-CERT', 'name' => 'Existing certificate fee', 'is_active' => true]);
    $this->actingAs($this->operator)->putJson('/api/v1/academic-expenses/'.$item->id, ['name' => 'Updated certificate fee', 'is_active' => true])
        ->assertOk()->assertJsonPath('data.code', 'DEV-EXP-CERT');
    $this->putJson('/api/v1/academic-expenses/'.$item->id, ['code' => 'stuexp9999', 'name' => 'Attempted rename', 'is_active' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('code');
    expect($item->refresh()->code)->toBe('DEV-EXP-CERT');
});

it('stops at 9999 without creating a fifth digit or partial price record', function (): void {
    StudentExpenseType::query()->create(['code' => 'stuexp9999', 'name' => 'Last serial', 'is_active' => true]);
    $this->actingAs($this->operator)->postJson('/api/v1/academic-expenses', expenseControlPayload())->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->assertDatabaseCount('student_expense_types', 1);
    $this->assertDatabaseCount('student_expense_price_versions', 0);
});

it('validates price fields and refuses client ownership and approval identity', function (array $overrides, string $field): void {
    $this->actingAs($this->operator)->postJson('/api/v1/academic-expenses', expenseControlPayload($overrides))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('student_expense_types', 0);
    $this->assertDatabaseCount('student_expense_price_versions', 0);
})->with([
    'zero amount' => [['amount' => '0'], 'amount'],
    'negative amount' => [['amount' => '-2'], 'amount'],
    'overprecision' => [['amount' => '1.001'], 'amount'],
    'past date' => [['effective_from' => '2026-12-02'], 'effective_from'],
    'invalid date' => [['effective_from' => '2026-02-31'], 'effective_from'],
    'end before start' => [['effective_to' => '2026-12-02'], 'effective_to'],
    'invalid status' => [['status' => 'confirmed'], 'status'],
    'client institute' => [['institute_id' => 1], 'institute_id'],
    'client branch' => [['branch_id' => 1], 'branch_id'],
    'client code' => [['code' => 'stuexp4321'], 'code'],
    'client approver' => [['approved_by' => 1], 'approved_by'],
    'blank name' => [['name' => '   '], 'name'],
]);

it('edits a type and deactivates it without deleting its price history', function (): void {
    $id = expenseControlCreate($this);
    $this->putJson('/api/v1/academic-expenses/'.$id, ['name' => 'Certificate processing', 'description' => null, 'is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonCount(1, 'data.price_versions');
    $this->postJson('/api/v1/academic-expenses/'.$id.'/prices', expenseControlPayload(['effective_from' => '2026-12-04']))
        ->assertUnprocessable()->assertJsonValidationErrors('is_active');
    $this->assertDatabaseCount('student_expense_price_versions', 1);
});

it('saves drafts without changing current prices then records the real approver', function (): void {
    $id = expenseControlCreate($this);
    $response = $this->postJson('/api/v1/academic-expenses/'.$id.'/prices', expenseControlPayload(['amount' => '600.00', 'effective_from' => '2026-12-10', 'status' => 'draft']))
        ->assertCreated()->assertJsonPath('data.price_versions.0.status', 'draft')->assertJsonPath('data.price_versions.0.approved_by', null);
    $price = $response->json('data.price_versions.0.id');
    $this->assertDatabaseHas('student_expense_price_versions', ['student_expense_type_id' => $id, 'version_number' => 1, 'effective_to' => null]);
    $this->postJson('/api/v1/academic-expenses/'.$id.'/prices/'.$price.'/approve')->assertOk()
        ->assertJsonPath('data.price_versions.0.approved_by', 'Catalog Operator');
    expect(StudentExpensePriceVersion::query()->where('student_expense_type_id', $id)->where('version_number', 1)->firstOrFail()->effective_to->toDateString())->toBe('2026-12-09');
});

it('edits a draft while locking all approved prices', function (): void {
    $id = expenseControlCreate($this, ['status' => 'draft']);
    $price = StudentExpensePriceVersion::query()->firstOrFail()->id;
    $this->putJson("/api/v1/academic-expenses/{$id}/prices/{$price}", expenseControlPayload(['amount' => '650.00']))
        ->assertOk()->assertJsonCount(1, 'data.price_versions')->assertJsonPath('data.price_versions.0.amount', '650.00');
    $this->putJson("/api/v1/academic-expenses/{$id}/prices/{$price}", expenseControlPayload(['amount' => '750.00']))
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->postJson("/api/v1/academic-expenses/{$id}/prices/{$price}/approve")->assertUnprocessable();
    $this->assertDatabaseHas('student_expense_price_versions', ['id' => $price, 'amount' => '650.00', 'version_number' => 1]);
});

it('rejects expired drafts and allows correcting their dates before approval', function (): void {
    $id = expenseControlCreate($this, ['status' => 'draft']);
    $price = StudentExpensePriceVersion::query()->firstOrFail()->id;
    $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00:00', 'Asia/Dhaka'));
    $this->postJson("/api/v1/academic-expenses/{$id}/prices/{$price}/approve")->assertUnprocessable()->assertJsonValidationErrors('effective_from');
    $this->putJson("/api/v1/academic-expenses/{$id}/prices/{$price}", expenseControlPayload(['effective_from' => '2026-12-04']))->assertOk();
});

it('closes adjacent prices when inserting between approved scheduled versions', function (): void {
    $id = expenseControlCreate($this);
    $this->postJson("/api/v1/academic-expenses/{$id}/prices", expenseControlPayload(['amount' => '700.00', 'effective_from' => '2026-12-20']))->assertCreated();
    $this->postJson("/api/v1/academic-expenses/{$id}/prices", expenseControlPayload(['amount' => '600.00', 'effective_from' => '2026-12-10']))->assertCreated();
    expect(StudentExpensePriceVersion::query()->where('student_expense_type_id', $id)->where('version_number', 1)->firstOrFail()->effective_to->toDateString())->toBe('2026-12-09');
    expect(StudentExpensePriceVersion::query()->where('student_expense_type_id', $id)->where('version_number', 3)->firstOrFail()->effective_to->toDateString())->toBe('2026-12-19');
    $this->assertDatabaseHas('student_expense_price_versions', ['student_expense_type_id' => $id, 'version_number' => 2, 'effective_to' => null]);
});

it('rolls back rejected overlapping prices and duplicate start dates', function (): void {
    $id = expenseControlCreate($this);
    $this->postJson("/api/v1/academic-expenses/{$id}/prices", expenseControlPayload())->assertUnprocessable()->assertJsonValidationErrors('effective_from');
    $this->assertDatabaseCount('student_expense_price_versions', 1);
    $this->postJson("/api/v1/academic-expenses/{$id}/prices", expenseControlPayload(['effective_from' => '2026-12-20']))->assertCreated();
    $this->postJson("/api/v1/academic-expenses/{$id}/prices", expenseControlPayload(['effective_from' => '2026-12-10', 'effective_to' => '2026-12-25']))->assertUnprocessable()->assertJsonValidationErrors('effective_to');
    $this->assertDatabaseCount('student_expense_price_versions', 2);
    expect(StudentExpensePriceVersion::query()->where('student_expense_type_id', $id)->where('version_number', 1)->firstOrFail()->effective_to->toDateString())->toBe('2026-12-19');
});

it('does not approve another expense types price', function (): void {
    $id = expenseControlCreate($this);
    $other = expenseControlCreate($this, ['name' => 'Examination fee', 'status' => 'draft']);
    $price = StudentExpensePriceVersion::query()->where('student_expense_type_id', $other)->firstOrFail()->id;
    $this->postJson("/api/v1/academic-expenses/{$id}/prices/{$price}/approve")->assertNotFound();
    $this->getJson('/api/v1/academic-expenses')->assertJsonCount(2, 'data');
});

it('lists and updates legacy institute-owned types while billing shared effective prices across branches', function (): void {
    // Billing options and catalog approvals must agree before midnight UTC in Bangladesh.
    $this->travelTo(CarbonImmutable::parse('2026-12-03 00:30:00', 'Asia/Dhaka'));
    $id = expenseControlCreate($this);
    $institute = Institute::query()->create(['code' => 'CAT-INST', 'name' => 'Catalog Test Institute', 'phone' => '01700000001', 'email' => 'catalog@example.invalid', 'address' => 'Test', 'is_active' => true]);
    $legacy = StudentExpenseType::query()->forceCreate(['institute_id' => $institute->id, 'code' => 'LEGACY-FEE', 'name' => 'Legacy fee', 'is_active' => true]);
    $this->getJson('/api/v1/academic-expenses')->assertJsonCount(2, 'data');
    $this->putJson('/api/v1/academic-expenses/'.$legacy->id, ['name' => 'Changed', 'is_active' => false])
        ->assertOk()->assertJsonPath('data.name', 'Changed');
    $this->assertDatabaseHas('student_expense_types', ['id' => $legacy->id, 'institute_id' => $institute->id]);
    $course = Course::query()->create(['institute_id' => $institute->id, 'code' => 'CAT-COURSE', 'name' => 'Catalog Course', 'duration_months' => 12, 'completion_period_months' => 15, 'is_active' => true]);
    $cash = PaymentMethod::query()->create(['institute_id' => $institute->id, 'code' => 'cat_cash', 'name' => 'Cash', 'is_active' => true]);
    $service = app(StudentPaymentService::class);
    foreach (['A', 'B'] as $suffix) {
        $branch = Branch::query()->create(['institute_id' => $institute->id, 'code' => 'CAT-'.$suffix, 'name' => 'Branch '.$suffix, 'phone' => '01700000001', 'address' => 'Test', 'is_active' => true]);
        $student = Student::factory()->create(['institute_id' => $institute->id, 'admission_branch_id' => $branch->id, 'student_code' => 'CAT-STU-'.$suffix]);
        $enrollment = Enrollment::query()->create(['enrollment_code' => 'CAT-ENR-'.$suffix, 'student_id' => $student->id, 'course_id' => $course->id, 'branch_id' => $branch->id, 'enrollment_date' => '2026-12-03', 'expected_completion_on' => '2027-12-03', 'completion_deadline_on' => '2028-03-03', 'status' => 'ongoing', 'is_active' => true]);
        EnrollmentTuition::set(['enrollment_id' => $enrollment->id, 'tuition_number' => 'CAT-TUI-'.$suffix, 'original_amount' => '1000.00', 'issued_on' => '2026-12-03', 'status' => 'issued']);
        $this->operator->update(['branch_id' => $branch->id]);
        $options = $service->billingOptions($student->student_code, $this->operator->fresh());
        expect($options['enrollments'][0]['expense_items'][0]['id'])->toBe($id);
        $result = $service->createOtherPayment(['student_id' => $student->student_code, 'enrollment_id' => $enrollment->id,
            'student_expense_type_id' => $id, 'amount' => '500.00', 'paid_at' => '2026-12-03',
            'payment_method_id' => $cash->id, 'idempotency_key' => 'catalog-bill-'.$suffix], $this->operator->fresh());
        expect($result['bill']['unit_amount'])->toBe('500.00');
    }
    $this->postJson("/api/v1/academic-expenses/{$id}/prices", expenseControlPayload(['effective_from' => '2026-12-04', 'amount' => '600.00']))->assertCreated();
    expect(StudentExpense::query()->pluck('unit_amount')->all())->toBe(['500.00', '500.00']);
    $this->assertDatabaseCount('student_other_payments', 2);
    $this->actingAs($this->operator)->putJson('/api/v1/academic-expenses/'.$id, ['name' => 'Certificate fee', 'is_active' => false])->assertOk();
    expect($service->billingOptions($student->student_code, $this->operator->fresh())['enrollments'][0]['expense_items'])->toBe([]);
});

it('keeps a draft unapproved when its expense type has been deactivated', function (): void {
    $id = expenseControlCreate($this, ['status' => 'draft']);
    $price = StudentExpensePriceVersion::query()->firstOrFail()->id;
    $this->putJson('/api/v1/academic-expenses/'.$id, ['name' => 'Certificate fee', 'is_active' => false])->assertOk();
    $this->postJson("/api/v1/academic-expenses/{$id}/prices/{$price}/approve")->assertUnprocessable()->assertJsonValidationErrors('is_active');
    $this->assertDatabaseHas('student_expense_price_versions', ['id' => $price, 'status' => 'draft', 'approved_by' => null]);
});
