<?php

use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

it('rejects zero or malformed course fees', function (): void {
    $course = createFeeControlCourse('AFEE-003', 'Invalid Fee Course');

    $this->actingAs(createFeeControlUser())
        ->putJson("/api/v1/academic-fees/courses/{$course->id}/fee", ['amount' => '0'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});
