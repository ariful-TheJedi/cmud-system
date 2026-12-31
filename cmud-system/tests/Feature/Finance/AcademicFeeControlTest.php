<?php

use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use App\Modules\Finance\Services\CourseFeeControlService;
use App\Modules\Institute\Services\Institute\InstituteBrandingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function createFeeControlCourse(string $code, string $name): Course
{
    $institute = Institute::query()->create([
        'code' => 'FEE-'.str_replace('-', '', $code),
        'name' => 'Academic Fee Institute',
        'phone' => '01700000301',
        'email' => strtolower($code).'@example.test',
        'address' => 'Test address',
        'is_active' => true,
    ]);

    return Course::query()->create([
        'institute_id' => $institute->id,
        'code' => $code,
        'name' => $name,
        'duration_months' => 12,
        'completion_period_months' => 15,
        'course_mode' => 'offline',
        'is_active' => true,
        'is_available_for_enrollment' => true,
    ]);
}

function createFeeControlUser(): User
{
    return User::query()->create([
        'name' => 'Finance Officer',
        'email' => 'academic-fee-officer@example.test',
        'password' => 'test-password',
        'is_active' => true,
        'is_super_admin' => true,
    ]);
}

it('searches courses and saves an approved default course fee', function (): void {
    $course = createFeeControlCourse('AFEE-001', 'Advanced Fee Course');
    $user = createFeeControlUser();

    $this->actingAs($user)
        ->getJson('/api/v1/academic-fees/courses?search=advanced')
        ->assertOk()
        ->assertJsonPath('data.0.id', $course->id)
        ->assertJsonPath('data.0.name', 'Advanced Fee Course');

    $this->actingAs($user)
        ->putJson("/api/v1/academic-fees/courses/{$course->id}/fee", ['amount' => '8500.00'])
        ->assertOk()
        ->assertJsonPath('data.amount', '8500.00')
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.approved_by', $user->id);

    expect(CoursePriceVersion::query()->where('course_id', $course->id)->count())->toBe(1);
});

it('closes the previous default fee version when a new fee is saved', function (): void {
    $course = createFeeControlCourse('AFEE-002', 'Versioned Fee Course');
    $user = createFeeControlUser();
    $previous = CoursePriceVersion::query()->create([
        'course_id' => $course->id,
        'branch_id' => null,
        'version_number' => 1,
        'amount' => '7000.00',
        'effective_from' => now()->subMonths(2)->toDateString(),
        'status' => 'approved',
        'approved_by' => $user->id,
        'approved_at' => now()->subMonths(2),
    ]);

    $this->actingAs($user)
        ->putJson("/api/v1/academic-fees/courses/{$course->id}/fee", ['amount' => '9000.00'])
        ->assertOk()
        ->assertJsonPath('data.version_number', 2);

    expect($previous->refresh()->effective_to->toDateString())->toBe(now()->subDay()->toDateString());
});

it('saves the explicitly selected effective date for a course fee', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00'));
    $course = createFeeControlCourse('AFEE-EFFECTIVE-DATE', 'Effective Date Course');

    $this->actingAs(createFeeControlUser())
        ->putJson("/api/v1/academic-fees/courses/{$course->id}/fee", [
            'amount' => '30000.00',
            'effective_from' => '2026-08-31',
        ])
        ->assertOk()
        ->assertJsonPath('data.effective_from', '2026-08-31T00:00:00.000000Z');

    $this->assertDatabaseHas('course_price_versions', [
        'course_id' => $course->id,
        'amount' => '30000.00',
        'effective_from' => '2026-08-31 00:00:00',
        'status' => 'approved',
    ]);
});

it('rejects zero or malformed course fees', function (): void {
    $course = createFeeControlCourse('AFEE-003', 'Invalid Fee Course');

    $this->actingAs(createFeeControlUser())
        ->putJson("/api/v1/academic-fees/courses/{$course->id}/fee", ['amount' => '0'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

it('returns only the current approved default fee instead of loading price history', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00:00'));
    $course = createFeeControlCourse('AFEE-CURRENT', 'Current Fee Course');
    $prices = [
        ['amount' => '5000.00', 'effective_from' => '2026-01-01', 'effective_to' => '2026-12-02', 'status' => 'approved'],
        ['amount' => '6000.00', 'effective_from' => '2026-12-03', 'effective_to' => '2026-12-31', 'status' => 'approved'],
        ['amount' => '7000.00', 'effective_from' => '2027-01-01', 'effective_to' => null, 'status' => 'approved'],
        ['amount' => '8000.00', 'effective_from' => '2026-12-03', 'effective_to' => null, 'status' => 'draft'],
    ];
    foreach ($prices as $index => $price) {
        $course->priceVersions()->create([...$price, 'version_number' => $index + 1]);
    }
    $response = $this->actingAs(createFeeControlUser())->getJson('/api/v1/academic-fees/courses?search=current')
        ->assertOk()->assertJsonCount(1, 'data.0.price_versions')
        ->assertJsonPath('data.0.price_versions.0.amount', '6000.00')
        ->assertJsonPath('data.0.price_versions.0.effective_from', '2026-12-03')
        ->assertJsonPath('data.0.price_versions.0.effective_to', '2026-12-31');
    expect($response->json('data.0'))->not->toHaveKeys(['description', 'created_at', 'updated_at']);
    expect($response->json('data.0.price_versions.0'))->not->toHaveKeys(['notes', 'approved_by', 'approved_at']);
    expect($course->priceVersions()->count())->toBe(4);
});

it('keeps partial name and code searches case insensitive with stable pagination', function (): void {
    $alpha = createFeeControlCourse('SEARCH-ALPHA', 'Alpha Medical Course');
    $beta = $alpha->replicate();
    $beta->fill(['code' => 'SEARCH-BETA', 'name' => 'Beta Medical Course'])->save();
    $this->actingAs(createFeeControlUser())->getJson('/api/v1/academic-fees/courses?search=MEDIC&per_page=1&page=2')
        ->assertOk()->assertJsonPath('total', 2)->assertJsonPath('current_page', 2)
        ->assertJsonPath('last_page', 2)->assertJsonPath('data.0.id', $beta->id)
        ->assertJsonPath('data.0.price_versions', []);
    $this->getJson('/api/v1/academic-fees/courses?search=ch-alp')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $alpha->id);
    $this->getJson('/api/v1/academic-fees/courses?search=no-match')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('total', 0);
});

it('fetches matching courses and their current fees with two queries regardless of result count', function (): void {
    $course = createFeeControlCourse('FAST-ONE', 'Fast Course One');
    foreach (['Two', 'Three', 'Four'] as $name) {
        $copy = $course->replicate();
        $copy->fill(['code' => 'FAST-'.strtoupper($name), 'name' => 'Fast Course '.$name])->save();
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $results = app(CourseFeeControlService::class)->searchCourses('fast', 100);
        $queryCount = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    expect($results->total())->toBe(4);
    expect($queryCount)->toBe(2);
});

it('skips page branding for JSON searches while keeping authentication', function (): void {
    $this->mock(InstituteBrandingService::class)->shouldNotReceive('get');
    $this->getJson('/api/v1/academic-fees/courses?search=fee')->assertUnauthorized();
    createFeeControlCourse('AFEE-JSON', 'JSON Fee Course');
    $this->actingAs(createFeeControlUser())->getJson('/api/v1/academic-fees/courses?search=json')->assertOk()->assertJsonCount(1, 'data');
});
