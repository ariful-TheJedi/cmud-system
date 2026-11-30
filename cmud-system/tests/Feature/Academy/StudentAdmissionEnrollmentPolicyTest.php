<?php

use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Modules\Academy\Services\Admissions\StudentAdmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('admits a student without creating an enrollment', function (): void {
    $institute = Institute::query()->create([
        'code' => 'ADMISSION-ENROLLMENT-POLICY-INSTITUTE',
        'name' => 'Admission Enrollment Policy Institute',
        'phone' => '01700000301',
        'email' => 'admission-enrollment-policy@example.test',
        'address' => 'Test address',
        'is_active' => true,
    ]);
    $branch = Branch::query()->create([
        'institute_id' => $institute->id,
        'code' => 'ADMISSION-ENROLLMENT-POLICY-BRANCH',
        'name' => 'Admission Enrollment Policy Branch',
        'phone' => '01700000302',
        'address' => 'Test branch address',
        'is_active' => true,
    ]);

    $this->postJson('/api/v1/students/admissions', [
        'student_code' => 'STU-ADMISSION-WITHOUT-ENROLLMENT',
        'admission_branch_id' => $branch->id,
        'full_name' => 'Unenrolled Admission Student',
        'phone_numbers' => ['01700000303'],
    ])->assertCreated()->assertJsonMissingPath('data.enrollment');

    $this->assertDatabaseHas('students', ['student_code' => 'STU-ADMISSION-WITHOUT-ENROLLMENT']);
    $this->assertDatabaseCount('enrollments', 0);
});

it('keeps admission business logic independent from the enrollment service', function (): void {
    $institute = Institute::query()->create([
        'code' => 'ADMISSION-SERVICE-INSTITUTE',
        'name' => 'Admission Service Institute',
        'phone' => '01700000311',
        'email' => 'admission-service@example.test',
        'address' => 'Service test address',
        'is_active' => true,
    ]);
    $branch = Branch::query()->create([
        'institute_id' => $institute->id,
        'code' => 'ADMISSION-SERVICE-BRANCH',
        'name' => 'Admission Service Branch',
        'phone' => '01700000312',
        'address' => 'Service branch address',
        'is_active' => true,
    ]);

    $student = app(StudentAdmissionService::class)->admit([
        'student_code' => 'STU-ADMISSION-SERVICE-ONLY',
        'admission_branch_id' => $branch->id,
        'full_name' => 'Admission Service Student',
        'phone_numbers' => ['01700000313'],
    ]);

    expect($student->student_code)->toBe('STU-ADMISSION-SERVICE-ONLY');
    $this->assertDatabaseCount('enrollments', 0);
});
