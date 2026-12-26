<?php

use App\Models\Finance\PaymentMethod;
use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('serves separate admission and enrollment pages with their required options', function (): void {
    $institute = Institute::query()->create([
        'code' => 'ADMISSION-PAGE-INSTITUTE',
        'name' => 'Admission Page Institute',
        'phone' => '01700000401',
        'email' => 'admission-page@example.test',
        'address' => 'Admission page address',
        'is_active' => true,
    ]);
    $branch = Branch::query()->create([
        'institute_id' => $institute->id,
        'code' => 'ADMISSION-PAGE-BRANCH',
        'name' => 'Admission Page Branch',
        'phone' => '01700000402',
        'address' => 'Admission page branch address',
        'is_active' => true,
    ]);
    $user = User::query()->create([
        'name' => 'Admission Page User',
        'email' => 'admission-page-user@example.test',
        'password' => 'password',
        'is_active' => true,
        'is_super_admin' => true,
        'branch_id' => $branch->id,
    ]);
    PaymentMethod::query()->create([
        'institute_id' => $institute->id,
        'code' => 'admission-page-cash',
        'name' => 'Cash',
        'is_active' => true,
    ]);
    $course = Course::query()->create([
        'institute_id' => $institute->id,
        'code' => 'ADMISSION-PAGE-COURSE',
        'name' => 'Admission Page Course',
        'duration_months' => 6,
        'completion_period_months' => 8,
        'is_active' => true,
        'status' => 'active',
        'is_available_for_enrollment' => true,
    ]);
    $course->branches()->attach($branch);
    Batch::query()->create([
        'course_id' => $course->id,
        'branch_id' => $branch->id,
        'code' => 'ADMISSION-PAGE-BATCH',
        'name' => 'Admission Page Batch',
        'starts_on' => now()->toDateString(),
        'expected_ends_on' => now()->addMonths(6)->toDateString(),
        'status' => 'active',
    ]);

    $this->actingAs($user)
        ->get('/academy/students/admission')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('academy/student-admission')
            ->has('branches', 1));

    $this->actingAs($user)
        ->get('/academy/students/enrollment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('academy/student-enrollment')
            ->where('branches.0.id', $branch->id)
            ->where('courses.0.id', $course->id)
            ->where('batches.0.course_id', $course->id)
            ->where('paymentMethods.0.name', 'Cash'));

    $this->actingAs($user)
        ->get('/settings/academy')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/academy')
            ->where('branches.0.id', $branch->id)
            ->where('branches.0.batches.0.course_id', $course->id));
});
