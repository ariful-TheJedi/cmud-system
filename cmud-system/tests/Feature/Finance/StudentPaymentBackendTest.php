<?php

use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Student;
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
use App\Modules\Finance\Services\StudentFinance\StudentPaymentService;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\EnrollmentTuition;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Create a minimal isolated branch billing setup against the migrated test schema. */
function studentPaymentApiFixture(): array
{
    $institute = Institute::query()->create(['code' => 'SPA-'.fake()->unique()->numerify('####'), 'name' => 'Student Payment API Institute', 'phone' => '01700000001', 'email' => fake()->unique()->safeEmail(), 'address' => 'API fixture', 'is_active' => true]);
    $branch = Branch::query()->create(['institute_id' => $institute->id, 'code' => 'SPB-'.fake()->unique()->numerify('####'), 'name' => 'Student Payment Branch', 'phone' => '01700000002', 'address' => 'API fixture branch', 'is_active' => true]);
    $student = Student::factory()->create(['institute_id' => $institute->id, 'admission_branch_id' => $branch->id, 'student_code' => 'SP-STU-'.fake()->unique()->numerify('####'), 'full_name' => 'Receipt Test Student']);
    $course = Course::query()->create(['institute_id' => $institute->id, 'code' => 'SPC-'.fake()->unique()->numerify('####'), 'name' => 'Receipt Test Course', 'duration_months' => 12, 'completion_period_months' => 15, 'is_active' => true]);
    $enrollment = Enrollment::query()->create(['enrollment_code' => 'SPE-'.fake()->unique()->numerify('####'), 'student_id' => $student->id, 'course_id' => $course->id, 'branch_id' => $branch->id, 'enrollment_date' => now()->toDateString(), 'expected_completion_on' => now()->addYear()->toDateString(), 'completion_deadline_on' => now()->addMonths(15)->toDateString(), 'status' => 'ongoing', 'is_active' => true]);
    EnrollmentTuition::set(['enrollment_id' => $enrollment->id, 'tuition_number' => 'SPT-'.fake()->unique()->numerify('####'), 'original_amount' => '1000.00', 'waiver_amount' => '100.00', 'issued_on' => now()->toDateString(), 'status' => 'issued']);
    $user = User::query()->create(['name' => 'Student Billing Operator', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true, 'branch_id' => $branch->id]);
    DB::table('user_branches')->insert(['user_id' => $user->id, 'branch_id' => $branch->id]);
    $user->permissions()->sync(Permission::query()->whereIn('name', [
        'finance.student_payments.view', 'finance.student_tuition_payments.create', 'finance.student_other_payments.create',
    ])->where('guard_name', 'web')->pluck('id'));
    $enrollment->update(['tuition_waiver_approved_by' => $user->id, 'tuition_waiver_approved_at' => now()]);
    $enrollment->refresh();
    $cash = PaymentMethod::query()->create(['institute_id' => $institute->id, 'code' => 'sp_cash', 'name' => 'Cash', 'is_active' => true]);
    $mobile = PaymentMethod::query()->create(['institute_id' => $institute->id, 'code' => 'sp_mobile_banking', 'name' => 'Mobile Banking', 'requires_transaction_reference' => true, 'requires_sender_phone' => true, 'is_active' => true]);
    $item = StudentExpenseType::query()->forceCreate(['institute_id' => $institute->id, 'code' => 'SPX-'.fake()->unique()->numerify('####'), 'name' => 'Examination Fee', 'is_active' => true]);
    StudentExpensePriceVersion::query()->create(['student_expense_type_id' => $item->id, 'branch_id' => $branch->id, 'course_id' => $course->id, 'version_number' => 1, 'amount' => '200.00', 'effective_from' => '2020-01-01', 'status' => 'approved']);

    return compact('institute', 'branch', 'student', 'course', 'enrollment', 'user', 'cash', 'mobile', 'item');
}

function studentPaymentPayload(array $fixture, array $overrides = []): array
{
    return array_merge([
        'student_id' => $fixture['student']->student_code,
        'enrollment_id' => $fixture['enrollment']->id,
        'amount' => '100.00',
        'paid_at' => now()->toDateString(),
        'payment_method_id' => $fixture['cash']->id,
        'idempotency_key' => (string) Str::uuid(),
    ], $overrides);
}

/** Stub bKash's token grant and completed-transaction lookup for server-side verification. */
function fakeStudentPaymentBkashVerification(string $trxId, string $amount, array $transactionOverrides = []): void
{
    Cache::flush();
    Config::set('services.bkash', [
        'ca_bundle' => true,
        'timeout' => 30,
        'token_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/token/grant',
        'transaction_search_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/general/searchTransaction',
        'app_key' => 'test-app-key',
        'app_secret' => 'test-app-secret',
        'username' => 'test-username',
        'password' => 'test-password',
    ]);
    Http::fake([
        '*/checkout/token/grant' => Http::response(['id_token' => 'test-token', 'expires_in' => 3600]),
        '*/tokenized/checkout/general/searchTransaction' => Http::response(array_merge([
            'statusCode' => '0000',
            'trxID' => $trxId,
            'amount' => $amount,
            'currency' => 'BDT',
            'transactionStatus' => 'Completed',
            'customerMsisdn' => '01700000000',
        ], $transactionOverrides)),
    ]);
}

it('limits verification per user and resets the quota after a minute', function (): void {
    $fixture = studentPaymentApiFixture();
    $other = User::query()->create([
        'name' => 'Second Billing Operator', 'email' => 'second-billing@example.test',
        'password' => 'password', 'is_active' => true, 'branch_id' => $fixture['branch']->id,
    ]);
    $other->branches()->attach($fixture['branch']->id);
    $other->permissions()->sync($fixture['user']->permissions()->pluck('permissions.id'));
    fakeStudentPaymentBkashVerification('BKRATE123', '100.00');
    Http::preventStrayRequests();
    $payload = ['trx_id' => 'BKRATE123', 'amount' => '100.00', 'payer_phone' => '01700000000'];
    $this->actingAs($fixture['user']);
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->postJson('/api/v1/bkash/verify-transaction', $payload)->assertOk();
    }
    $sentBeforeLimit = Http::recorded()->count();
    expect(Http::recorded(fn ($request): bool => str_ends_with($request->url(), '/searchTransaction'))->count())->toBe(30);
    $this->postJson('/api/v1/bkash/verify-transaction', $payload)
        ->assertStatus(429)->assertHeader('Retry-After')
        ->assertJsonPath('message', 'Too many bKash verification requests. Please wait before trying again.');
    Http::assertSentCount($sentBeforeLimit);

    // Operators behind the same office IP have independent allowances.
    $this->actingAs($other)->postJson('/api/v1/bkash/verify-transaction', $payload)->assertOk();
    $this->travel(61)->seconds();
    $this->actingAs($fixture['user'])->postJson('/api/v1/bkash/verify-transaction', $payload)->assertOk();
    expect(Http::recorded(fn ($request): bool => str_ends_with($request->url(), '/searchTransaction'))->count())->toBe(32);
});

it('shares the payment submission limit across tuition expenses and initial enrollment', function (): void {
    $fixture = studentPaymentApiFixture();
    $fixture['user']->permissions()->attach(Permission::query()->where('name', 'academy.enrollments.create')->where('guard_name', 'web')->firstOrFail());
    fakeStudentPaymentBkashVerification('BKRATE123', '100.00');
    $this->actingAs($fixture['user']);
    $payload = studentPaymentPayload($fixture);
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $this->postJson('/api/v1/student-payments/tuition', $payload)->assertSuccessful();
    }
    foreach (['/api/v1/student-payments/tuition', '/api/v1/student-payments/other-expenses', '/api/v1/students/'.$fixture['student']->student_code.'/enrollments'] as $path) {
        $this->postJson($path, [])->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Too many payment submissions. Please wait before trying again.');
    }
    $this->assertDatabaseCount('student_tuition_payments', 1);
    $this->assertDatabaseCount('student_other_payments', 0);
    Http::assertNothingSent();

    // Reaching the submission quota does not consume the verification quota.
    $this->postJson('/api/v1/bkash/verify-transaction', ['trx_id' => 'BKRATE123', 'amount' => '100.00', 'payer_phone' => '01700000000'])->assertOk();
    Http::assertSentCount(2);
    $this->travel(61)->seconds();
    $this->postJson('/api/v1/student-payments/tuition', $payload)->assertOk();
    $this->assertDatabaseCount('student_tuition_payments', 1);
});

it('holds the shared bKash lock through receipt insertion and commit', function (string $path): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BKLOCK123', '100.00');
    $probe = Cache::lock('bkash-payment-processing', 180);
    $sawInsert = false;
    $sawCommit = false;
    $model = $path === 'tuition' ? StudentTuitionPayment::class : StudentExpensePayment::class;
    Event::listen('eloquent.creating: '.$model, function () use ($probe, &$sawInsert): void {
        $sawInsert = true;
        expect($probe->get())->toBeFalse();
    });
    Event::listen(TransactionCommitted::class, function () use ($probe, &$sawCommit): void {
        $sawCommit = true;
        expect($probe->get())->toBeFalse();
    });

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/'.$path, studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id, 'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'BKLOCK123', 'payer_phone' => '01700000000',
    ]))->assertCreated();
    expect($sawInsert)->toBeTrue()->and($sawCommit)->toBeTrue();
    expect($probe->get())->toBeTrue();
    $probe->release();
})->with(['tuition', 'other-expenses']);

it('keeps the lock across an outer enrollment-style transaction without reacquiring it', function (): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BKNEST123', '100.00');
    $payload = studentPaymentPayload($fixture, [
        'payment_method_id' => $fixture['mobile']->id, 'transaction_reference' => 'BKNEST123', 'payer_phone' => '01700000000',
    ]);
    $service = app(StudentPaymentService::class);
    $probe = Cache::lock('bkash-payment-processing', 180);
    $service->withPaymentProcessingLock($payload, function () use ($service, $payload, $fixture, $probe): void {
        DB::transaction(function () use ($service, $payload, $fixture, $probe): void {
            $service->createTuitionPayment($payload, $fixture['user']);
            expect($probe->get())->toBeFalse();
        });
        expect($probe->get())->toBeFalse();
    });
    expect($probe->get())->toBeTrue();
    $probe->release();
});

it('releases the bKash processing lock when verification fails', function (): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BKLOCK123', '99.99');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, [
        'payment_method_id' => $fixture['mobile']->id, 'transaction_reference' => 'BKLOCK123', 'payer_phone' => '01700000000',
    ]))->assertUnprocessable()->assertJsonValidationErrors('amount');
    $probe = Cache::lock('bkash-payment-processing', 180);
    expect($probe->get())->toBeTrue();
    $probe->release();
    $this->assertDatabaseCount('student_tuition_payments', 0);
});

it('returns a retryable conflict without verifying or saving when the processing lock times out', function (string $path): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BKLOCK123', '100.00');
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('block')->once()->with(10, Mockery::type('callable'))->andThrow(new LockTimeoutException);
    Cache::partialMock()->shouldReceive('lock')->once()->with('bkash-payment-processing', 180)->andReturn($lock);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/'.$path, studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id, 'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'BKLOCK123', 'payer_phone' => '01700000000',
    ]))->assertStatus(409)->assertHeader('Retry-After', '10')
        ->assertJsonPath('message', 'Another bKash payment is being processed. Please try again shortly.');
    Http::assertNothingSent();
    $this->assertDatabaseCount('student_tuition_payments', 0);
    $this->assertDatabaseCount('student_other_payments', 0);
    $this->assertDatabaseCount('student_expenses', 0);
})->with(['tuition', 'other-expenses']);

it('allows cash collection while the bKash processing lock is occupied', function (): void {
    $fixture = studentPaymentApiFixture();
    Http::fake();
    $lock = Cache::lock('bkash-payment-processing', 180);
    expect($lock->get())->toBeTrue();
    try {
        $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture))->assertCreated();
        Http::assertNothingSent();
    } finally {
        $lock->release();
    }
});

it('allows each verification permission and returns the new service response', function (string $permission): void {
    $fixture = studentPaymentApiFixture();
    $fixture['user']->permissions()->sync(Permission::query()->where('name', $permission)->where('guard_name', 'web')->pluck('id'));
    fakeStudentPaymentBkashVerification('BK123456', '100.00');

    $this->actingAs($fixture['user'])->postJson('/api/v1/bkash/verify-transaction', [
        'trx_id' => ' bk123456 ', 'amount' => '100.00', 'payer_phone' => '01700000000',
    ])->assertOk()->assertJsonPath('data.verified', true)
        ->assertJsonPath('data.trx_id', 'BK123456')
        ->assertJsonPath('data.actual_amount', '100.00');
})->with(['finance.student_tuition_payments.create', 'finance.student_other_payments.create', 'academy.enrollments.create']);

it('uses the environment-selected base URL in the verification controller', function (): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BKBASE123', '100.00');
    Config::set('services.bkash.base_url', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/');
    Config::set('services.bkash.token_url', null);
    Config::set('services.bkash.transaction_search_url', null);
    Http::preventStrayRequests();

    $this->actingAs($fixture['user'])->postJson('/api/v1/bkash/verify-transaction', [
        'trx_id' => 'BKBASE123', 'amount' => '100.00', 'payer_phone' => '01700000000',
    ])->assertOk()->assertJsonPath('data.verified', true);
});

it('rejects unauthorized verification before contacting bKash', function (): void {
    $fixture = studentPaymentApiFixture();
    $fixture['user']->permissions()->detach();
    Http::fake();
    $this->actingAs($fixture['user'])->postJson('/api/v1/bkash/verify-transaction', [
        'trx_id' => 'BK123456', 'amount' => '100.00', 'payer_phone' => '01700000000',
    ])->assertForbidden();
    Http::assertNothingSent();
});

it('verifies then records student payments using the same bKash module', function (string $path): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BKFLOW123', '100.00');
    Http::preventStrayRequests();
    $this->actingAs($fixture['user'])->postJson('/api/v1/bkash/verify-transaction', [
        'trx_id' => 'BKFLOW123', 'amount' => '100.00', 'payer_phone' => '01700000000',
    ])->assertOk()->assertJsonPath('data.verified', true);

    $payload = studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id,
        'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'BKFLOW123', 'payer_phone' => '01700000000',
    ]);
    $this->postJson('/api/v1/student-payments/'.$path, $payload)->assertCreated();
    $payment = $path === 'tuition' ? StudentTuitionPayment::query()->firstOrFail() : StudentExpensePayment::query()->firstOrFail();
    expect($payment->verification_method)->toBe('bkash_api')
        ->and($payment->verification_response['verified'])->toBeTrue()
        ->and($payment->verification_reference)->toBe('BKFLOW123')
        ->and($payment->status)->toBe('confirmed');
    Http::assertSentCount(4);

    $this->postJson('/api/v1/student-payments/'.$path, $payload)->assertOk()->assertJsonPath('data.idempotent_replay', true);
    Http::assertSentCount(4);
})->with(['tuition', 'other-expenses']);

it('rechecks the amount at save time after a successful bKash preview', function (string $path): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BKFLOW123', '100.00');
    Http::preventStrayRequests();
    $this->actingAs($fixture['user'])->postJson('/api/v1/bkash/verify-transaction', [
        'trx_id' => 'BKFLOW123', 'amount' => '100.00', 'payer_phone' => '01700000000',
    ])->assertOk()->assertJsonPath('data.verified', true);

    $this->postJson('/api/v1/student-payments/'.$path, studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id,
        'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'BKFLOW123', 'payer_phone' => '01700000000', 'amount' => '100.01',
        'verified' => true,
    ]))->assertUnprocessable()->assertJsonValidationErrors('amount');
    Http::assertSentCount(4);
    $this->assertDatabaseCount('student_tuition_payments', 0);
    $this->assertDatabaseCount('student_other_payments', 0);
    $this->assertDatabaseCount('student_expenses', 0);
})->with(['tuition', 'other-expenses']);

it('requires the matching permission to save student payments', function (string $path, string $permission): void {
    $fixture = studentPaymentApiFixture();
    $fixture['user']->permissions()->sync(Permission::query()->where('name', $permission)->where('guard_name', 'web')->pluck('id'));
    Http::fake();

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/'.$path, studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id,
    ]))->assertForbidden();
    Http::assertNothingSent();
    $this->assertDatabaseCount('student_tuition_payments', 0);
    $this->assertDatabaseCount('student_other_payments', 0);
})->with([
    'read permission cannot collect tuition' => ['tuition', 'finance.student_payments.view'],
    'expense permission cannot collect tuition' => ['tuition', 'finance.student_other_payments.create'],
    'tuition permission cannot collect expenses' => ['other-expenses', 'finance.student_tuition_payments.create'],
]);

it('does not persist student payments when bKash is unavailable', function (string $path, string $failure, int $status): void {
    $fixture = studentPaymentApiFixture();
    Config::set('services.bkash', [
        'token_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/token/grant',
        'transaction_search_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout/general/searchTransaction',
        'app_key' => 'test-app-key', 'app_secret' => 'test-app-secret',
        'username' => 'test-username', 'password' => 'test-password',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        '*/tokenized/checkout/token/grant' => Http::response(['id_token' => 'test-token']),
        '*/tokenized/checkout/general/searchTransaction' => $failure === 'connection'
            ? Http::failedConnection() : Http::response('upstream failure', 500),
    ]);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/'.$path, studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id,
        'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'BKFAIL123', 'payer_phone' => '01700000000',
    ]))->assertStatus($status);
    $this->assertDatabaseCount('student_tuition_payments', 0);
    $this->assertDatabaseCount('student_other_payments', 0);
    $this->assertDatabaseCount('student_expenses', 0);
})->with([
    'tuition connection failure' => ['tuition', 'connection', 503],
    'expense connection failure' => ['other-expenses', 'connection', 503],
    'tuition provider failure' => ['tuition', 'http', 502],
    'expense provider failure' => ['other-expenses', 'http', 502],
]);

it('stores normalized bKash references and rejects reuse across receipt types', function (): void {
    $fixture = studentPaymentApiFixture();
    fakeStudentPaymentBkashVerification('BK123456', '100.00');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, [
        'payment_method_id' => $fixture['mobile']->id, 'transaction_reference' => 'bk123456', 'payer_phone' => '01700000000',
    ]))->assertCreated();
    expect(StudentTuitionPayment::query()->firstOrFail()->transaction_reference)->toBe('BK123456');

    $this->postJson('/api/v1/student-payments/other-expenses', studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id, 'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'bK123456', 'payer_phone' => '01700000000', 'amount' => '200.00',
    ]))->assertUnprocessable()->assertJsonValidationErrors('transaction_reference');
    $this->assertDatabaseCount('student_other_payments', 0);
    $this->assertDatabaseCount('student_expenses', 0);
});

it('rejects malformed verification input before contacting bKash', function (array $payload, string $field): void {
    $fixture = studentPaymentApiFixture();
    $fixture['user']->permissions()->attach(Permission::query()->where('name', 'academy.enrollments.create')->where('guard_name', 'web')->firstOrFail());
    Http::fake();
    $this->actingAs($fixture['user'])->postJson('/api/v1/bkash/verify-transaction', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    Http::assertNothingSent();
})->with([
    'invalid id' => [['trx_id' => 'BAD-ID', 'amount' => '100.00', 'payer_phone' => '01700000000'], 'trx_id'],
    'array id' => [['trx_id' => [], 'amount' => '100.00', 'payer_phone' => '01700000000'], 'trx_id'],
    'zero amount' => [['trx_id' => 'BK123456', 'amount' => '0', 'payer_phone' => '01700000000'], 'amount'],
    'scientific amount' => [['trx_id' => 'BK123456', 'amount' => '1e2', 'payer_phone' => '01700000000'], 'amount'],
    'precision' => [['trx_id' => 'BK123456', 'amount' => '100.001', 'payer_phone' => '01700000000'], 'amount'],
]);

it('rejects tuition collection when the enrollment has no fixed course fee', function (): void {
    $fixture = studentPaymentApiFixture();
    $fixture['enrollment']->update([
        'tuition_number' => null,
        'tuition_original_amount' => null,
        'tuition_status' => null,
    ]);
    $this->actingAs($fixture['user'])
        ->getJson('/api/v1/students/search?student_code='.$fixture['student']->student_code)
        ->assertOk()
        ->assertJsonPath('data.student.student_code', $fixture['student']->student_code)
        ->assertJsonCount(0, 'data.enrollments');

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', [
        ...studentPaymentPayload($fixture),
        'enrollment_id' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors('enrollment_id');

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => '1500.00']))
        ->assertUnprocessable();
    $this->assertDatabaseCount('student_tuition_payments', 0);
});

it('returns active bill items even when no price is currently effective', function (): void {
    $fixture = studentPaymentApiFixture();
    $unpricedItem = StudentExpenseType::query()->forceCreate([
        'institute_id' => $fixture['institute']->id,
        'code' => 'SPX-UNPRICED-'.fake()->unique()->numerify('####'),
        'name' => 'Unpriced Certificate Fee',
        'is_active' => true,
    ]);

    $response = $this->actingAs($fixture['user'])
        ->getJson('/api/v1/students/search?student_code='.$fixture['student']->student_code)
        ->assertOk();

    $response->assertJsonPath('data.enrollments.0.expense_items.0.name', 'Examination Fee');
    $response->assertJsonPath('data.enrollments.0.expense_items.0.price.amount', '200.00');
    $response->assertJsonPath('data.enrollments.0.expense_items.1.id', $unpricedItem->id);
    $response->assertJsonPath('data.enrollments.0.expense_items.1.name', 'Unpriced Certificate Fee');
    $response->assertJsonPath('data.enrollments.0.expense_items.1.price', null);
});

it('rejects an initial payment above the agreed course fee without creating a receipt or activating enrollment', function (string $amount): void {
    $fixture = studentPaymentApiFixture();
    $fixture['enrollment']->update(['status' => 'pending_payment', 'is_active' => false]);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => $amount]))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->assertDatabaseCount('student_tuition_payments', 0);
    expect($fixture['enrollment']->fresh()->getRawOriginal('status'))->toBe('pending_payment')
        ->and($fixture['enrollment']->fresh()->is_active)->toBeFalse();
})->with(['one paisa above discounted fee' => '900.01', 'original fee before discount' => '1000.00', 'above original fee' => '1500.00']);

it('caps cumulative payments at the discounted fee and preserves full-payment retries', function (): void {
    $fixture = studentPaymentApiFixture();
    $this->actingAs($fixture['user']);
    $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => '600.00']))->assertCreated();
    $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => '300.01']))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $final = studentPaymentPayload($fixture, ['amount' => '300.00']);
    $this->postJson('/api/v1/student-payments/tuition', $final)->assertCreated();
    $this->postJson('/api/v1/student-payments/tuition', $final)->assertOk()->assertJsonPath('data.idempotent_replay', true);
    $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => '0.01']))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->assertDatabaseCount('student_tuition_payments', 2);
    expect((float) StudentTuitionPayment::query()->sum('amount'))->toBe(900.0);
});

it('verifies mobile payments before counting confirmed tuition receipts toward the limit', function (): void {
    $fixture = studentPaymentApiFixture();
    $this->actingAs($fixture['user']);
    $mobile = studentPaymentPayload($fixture, [
        'amount' => '600.00', 'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'LIMITBKASH01', 'payer_phone' => '01700000000',
    ]);
    fakeStudentPaymentBkashVerification('LIMITBKASH01', '600.00');
    $this->postJson('/api/v1/student-payments/tuition', $mobile)->assertCreated()->assertJsonPath('data.status', 'confirmed');
    foreach ([$fixture['cash']->id, $fixture['mobile']->id] as $methodId) {
        $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, [
            ...$mobile, 'amount' => '300.01', 'payment_method_id' => $methodId,
            'idempotency_key' => (string) Str::uuid(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('amount');
    }
    $verified = StudentTuitionPayment::query()->firstOrFail();
    expect($verified->verified_at)->not->toBeNull()
        ->and($verified->verification_method)->toBe('bkash_api');
    $verified->update(['status' => 'rejected']);
    $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => '900.00']))->assertCreated();
});

it('keeps tuition payment limits independent between enrollments', function (): void {
    $fixture = studentPaymentApiFixture();
    $other = $fixture['enrollment']->replicate();
    $other->enrollment_code = 'INDEPENDENT-LIMIT';
    $other->tuition_number = null;
    $other->save();
    $this->actingAs($fixture['user']);
    $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => '900.00']))->assertCreated();
    $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, [
        'enrollment_id' => $other->id, 'amount' => '900.00',
    ]))->assertCreated();
    expect((float) $other->tuitionPayments()->sum('amount'))->toBe(900.0);
});

it('accepts exact decimal installments without allowing an extra paisa', function (): void {
    $fixture = studentPaymentApiFixture();
    $fixture['enrollment']->update(['tuition_original_amount' => '0.30', 'tuition_waiver_amount' => '0.00']);
    $this->actingAs($fixture['user']);
    foreach (['0.10', '0.20'] as $amount) {
        $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => $amount]))->assertCreated();
    }
    $this->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture, ['amount' => '0.01']))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->assertDatabaseCount('student_tuition_payments', 2);
});

it('blocks collections for cancelled tuition or unapproved adjustments', function (array $changes): void {
    $fixture = studentPaymentApiFixture();
    $fixture['enrollment']->update($changes);
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->assertDatabaseCount('student_tuition_payments', 0);
})->with([
    'cancelled' => [['tuition_status' => 'cancelled']],
    'unapproved discount' => [['tuition_waiver_approved_at' => null]],
    'discount exceeds original fee' => [['tuition_waiver_amount' => '1000.01']],
    'negative discount' => [['tuition_waiver_amount' => '-0.01']],
]);

it('lists selectable tuition enrollment and records cash against the explicitly selected enrollment', function (): void {
    $fixture = studentPaymentApiFixture();
    $otherEnrollment = Enrollment::query()->create([
        'enrollment_code' => 'SPE-SECOND-'.fake()->unique()->numerify('####'),
        'student_id' => $fixture['student']->id,
        'course_id' => $fixture['course']->id,
        'branch_id' => $fixture['branch']->id,
        'enrollment_date' => now()->subDay()->toDateString(),
        'expected_completion_on' => now()->addYear()->toDateString(),
        'completion_deadline_on' => now()->addMonths(15)->toDateString(),
        'status' => 'ongoing',
        'is_active' => true,
    ]);
    EnrollmentTuition::set(['enrollment_id' => $otherEnrollment->id, 'original_amount' => '1000.00', 'waiver_amount' => '0.00']);
    $this->actingAs($fixture['user'])->getJson('/api/v1/students/search?student_code='.$fixture['student']->student_code)
        ->assertOk()->assertJsonCount(2, 'data.enrollments');

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', studentPaymentPayload($fixture))
        ->assertCreated()->assertJsonPath('data.status', 'confirmed');

    expect(StudentTuitionPayment::query()->firstOrFail()->enrollment_id)->toBe($fixture['enrollment']->id)
        ->and(StudentTuitionPayment::query()->firstOrFail()->financial_account_id)->toBeNull()
        ->and($otherEnrollment->exists)->toBeTrue();
});

it('requires a matching server-verified bKash transaction before creating tuition payment', function (): void {
    $fixture = studentPaymentApiFixture();
    $payload = studentPaymentPayload($fixture, ['payment_method_id' => $fixture['mobile']->id]);
    $verifiedDetails = $payload + [
        'transaction_reference' => 'BK123456',
        'payer_phone' => '01700000000',
    ];

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors(['transaction_reference', 'payer_phone']);
    fakeStudentPaymentBkashVerification('BK123456', '100.00');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', $verifiedDetails)
        ->assertCreated()->assertJsonPath('data.status', 'confirmed');

    $payment = StudentTuitionPayment::query()->firstOrFail();
    expect($payment->verified_at)->not->toBeNull()
        ->and($payment->verified_by)->toBe($fixture['user']->id)
        ->and($payment->verification_method)->toBe('bkash_api')
        ->and($payment->verification_reference)->toBe('BK123456')
        ->and($payment->verification_response['verified'])->toBeTrue()
        ->and($payment->financial_account_id)->toBeNull();
});

it('creates other bill and payment atomically and replays the same receipt key', function (): void {
    $fixture = studentPaymentApiFixture();
    $payload = studentPaymentPayload($fixture, ['student_expense_type_id' => $fixture['item']->id, 'amount' => '200.00']);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/other-expenses', $payload)
        ->assertCreated()->assertJsonPath('data.bill.payable_amount', '200.00');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/other-expenses', $payload)
        ->assertOk()->assertJsonPath('data.idempotent_replay', true);

    expect(StudentExpense::query()->count())->toBe(1)
        ->and(StudentExpensePayment::query()->count())->toBe(1)
        ->and(StudentExpensePayment::query()->firstOrFail()->financial_account_id)->toBeNull();
});

it('verifies bKash other-expense payments before creating the bill and receipt', function (): void {
    $fixture = studentPaymentApiFixture();
    $payload = studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id,
        'payment_method_id' => $fixture['mobile']->id,
        'amount' => '200.00',
        'transaction_reference' => 'BKEXP123',
        'payer_phone' => '01700000000',
    ]);

    fakeStudentPaymentBkashVerification('BKEXP123', '200.00');
    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/other-expenses', $payload)
        ->assertCreated()->assertJsonPath('data.payment.status', 'confirmed');

    $payment = StudentExpensePayment::query()->firstOrFail();
    expect($payment->financial_account_id)->toBeNull()
        ->and($payment->verified_at)->not->toBeNull()
        ->and($payment->verification_method)->toBe('bkash_api')
        ->and($payment->transaction_reference)->toBe('BKEXP123')
        ->and($payment->payer_phone)->toBe('01700000000');
});

it('does not create a tuition payment when bKash rejects the transaction ID', function (): void {
    $fixture = studentPaymentApiFixture();
    $payload = studentPaymentPayload($fixture, [
        'payment_method_id' => $fixture['mobile']->id,
        'transaction_reference' => 'UNKNOWNTRX',
        'payer_phone' => '01700000000',
    ]);
    fakeStudentPaymentBkashVerification('UNKNOWNTRX', '100.00', [
        'statusCode' => '2029',
        'statusMessage' => 'Transaction not found',
        'trxID' => null,
        'amount' => null,
        'transactionStatus' => null,
    ]);

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/tuition', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('transaction_reference');

    $this->assertDatabaseCount('student_tuition_payments', 0);
    expect($fixture['enrollment']->fresh()->getRawOriginal('status'))->toBe('ongoing');
});

it('does not create an expense bill or receipt when bKash amount does not match', function (): void {
    $fixture = studentPaymentApiFixture();
    $payload = studentPaymentPayload($fixture, [
        'student_expense_type_id' => $fixture['item']->id,
        'payment_method_id' => $fixture['mobile']->id,
        'amount' => '200.00',
        'transaction_reference' => 'BKEXPMISMATCH',
        'payer_phone' => '01700000000',
    ]);
    fakeStudentPaymentBkashVerification('BKEXPMISMATCH', '199.00');

    $this->actingAs($fixture['user'])->postJson('/api/v1/student-payments/other-expenses', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('amount');

    $this->assertDatabaseCount('student_expenses', 0);
    $this->assertDatabaseCount('student_other_payments', 0);
});

it('searches both receipt sources by name and payment date while applying branch scope before pagination', function (): void {
    $fixture = studentPaymentApiFixture();
    $tuitionPayment = StudentTuitionPayment::query()->create([
        'enrollment_id' => $fixture['enrollment']->id,
        'payment_number' => 'SPT-RECEIPT-1',
        'payment_method_id' => $fixture['cash']->id,
        'financial_account_id' => null,
        'amount' => '100.00', 'paid_at' => now()->startOfDay(), 'status' => 'confirmed',
        'verified_at' => now(), 'verified_by' => $fixture['user']->id, 'recorded_by' => $fixture['user']->id,
    ]);
    $bill = StudentExpense::query()->create([
        'expense_number' => 'SP-BILL-1', 'student_id' => $fixture['student']->id, 'enrollment_id' => $fixture['enrollment']->id,
        'branch_id' => $fixture['branch']->id, 'student_expense_type_id' => $fixture['item']->id,
        'student_expense_price_version_id' => StudentExpensePriceVersion::query()->firstOrFail()->id,
        'description' => 'Exam', 'quantity' => '1.000', 'unit_amount' => '200.00', 'waiver_amount' => '0.00',
        'issued_on' => now()->toDateString(), 'status' => 'issued', 'recorded_by' => $fixture['user']->id,
    ]);
    StudentExpensePayment::query()->create([
        'student_expense_id' => $bill->id, 'payment_number' => 'SP-EXP-RECEIPT-1', 'payment_method_id' => $fixture['cash']->id,
        'financial_account_id' => null, 'amount' => '50.00', 'paid_at' => now()->startOfDay(),
        'status' => 'confirmed', 'verified_at' => now(), 'verified_by' => $fixture['user']->id, 'recorded_by' => $fixture['user']->id,
    ]);

    $this->actingAs($fixture['user'])->getJson('/api/v1/student-payments?search=Receipt%20Test&date='.now()->toDateString())
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', false);
    $this->actingAs($fixture['user'])->getJson('/api/v1/student-payments?search='.$fixture['student']->phone)
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.has_more', false);
    expect($tuitionPayment->exists)->toBeTrue();
});

it('keeps other branch student billing data hidden from a branch employee', function (): void {
    $fixture = studentPaymentApiFixture();
    $otherBranch = Branch::query()->create(['institute_id' => $fixture['institute']->id, 'code' => 'SP-OTHER-'.fake()->unique()->numerify('###'), 'name' => 'Other Branch', 'phone' => '01700000003', 'address' => 'Other branch', 'is_active' => true]);
    $otherStudent = Student::factory()->create(['institute_id' => $fixture['institute']->id, 'admission_branch_id' => $otherBranch->id, 'student_code' => 'OUT-'.fake()->unique()->numerify('####')]);
    Enrollment::query()->create(['enrollment_code' => 'OUT-ENR-'.fake()->unique()->numerify('####'), 'student_id' => $otherStudent->id, 'course_id' => $fixture['course']->id, 'branch_id' => $otherBranch->id, 'enrollment_date' => now()->toDateString(), 'expected_completion_on' => now()->addYear()->toDateString(), 'completion_deadline_on' => now()->addMonths(15)->toDateString(), 'status' => 'ongoing', 'is_active' => true]);

    $this->actingAs($fixture['user'])->getJson('/api/v1/students/search?student_code='.$otherStudent->student_code)->assertNotFound();
});
