<?php

namespace Tests\Feature\Academy;

use App\Models\Academy\Student;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentAdmissionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_admission_creates_only_the_student_record(): void
    {
        $institute = Institute::query()->create([
            'code' => 'TEST-INSTITUTE',
            'name' => 'Test Institute',
            'phone' => '01700000001',
            'email' => 'test-institute@example.test',
            'address' => 'Test Institute address',
            'is_active' => true,
        ]);

        $branch = Branch::query()->create([
            'institute_id' => $institute->id,
            'code' => 'TEST-DHK',
            'name' => 'Test Dhaka Branch',
            'phone' => '01700000002',
            'address' => 'Test Branch address',
            'is_active' => true,
        ]);

        $user = User::query()->create([
            'name' => 'Test Super Admin',
            'email' => 'test-super-admin@example.test',
            'password' => 'test-password',
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($user)->postJson('/api/v1/student/admission', [
            'admission_branch_id' => $branch->id,
            'full_name' => 'Test Student',
            'phone_numbers' => ['01712345678', '01812345678'],
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.student.full_name', 'Test Student')
            ->assertJsonStructure([
                'data' => [
                    'student' => ['student_code', 'full_name'],
                ],
            ]);

        $studentCode = $response->json('data.student.student_code');
        $this->assertIsString($studentCode);
        $this->assertSame('stu01712345678', $studentCode);

        $student = Student::query()->where('student_code', $studentCode)->firstOrFail();

        $this->assertDatabaseHas('students', [
            'student_code' => $studentCode,
            'institute_id' => $institute->id,
            'admission_branch_id' => $branch->id,
            'full_name' => 'Test Student',
            'phone' => '01712345678',
            'status' => 'active',
        ]);

        $this->assertSame(['01712345678', '01812345678'], $student->phone_numbers);

        $this->assertSame(1, Student::query()->where('student_code', $studentCode)->count());
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_student_admission_rejects_country_code_and_prefixed_phone_numbers(): void
    {
        $institute = Institute::query()->create([
            'code' => 'PHONE-POLICY-INSTITUTE', 'name' => 'Phone Policy Institute', 'phone' => '01700000011',
            'email' => 'phone-policy@example.test', 'address' => 'Phone policy address', 'is_active' => true,
        ]);
        $branch = Branch::query()->create([
            'institute_id' => $institute->id, 'code' => 'PHONE-POLICY-BRANCH', 'name' => 'Phone Policy Branch',
            'phone' => '01700000012', 'address' => 'Phone policy branch address', 'is_active' => true,
        ]);
        $user = User::query()->create([
            'name' => 'Phone Policy Admin', 'email' => 'phone-policy-admin@example.test', 'password' => 'test-password',
            'is_active' => true, 'is_super_admin' => true,
        ]);

        foreach (['+8801712345678', '8801712345678'] as $phone) {
            $this->actingAs($user)->postJson('/api/v1/student/admission', [
                'admission_branch_id' => $branch->id,
                'full_name' => 'Invalid Phone Student',
                'phone_numbers' => [$phone],
            ])->assertUnprocessable()->assertJsonValidationErrors('phone_numbers.0');
        }

        $this->assertDatabaseCount('students', 0);
    }

    public function test_student_admission_rejects_a_phone_already_used_by_any_student_phone_field(): void
    {
        $institute = Institute::query()->create([
            'code' => 'DUPLICATE-PHONE-INSTITUTE', 'name' => 'Duplicate Phone Institute', 'phone' => '01700000021',
            'email' => 'duplicate-phone@example.test', 'address' => 'Duplicate phone address', 'is_active' => true,
        ]);
        $branch = Branch::query()->create([
            'institute_id' => $institute->id, 'code' => 'DUPLICATE-PHONE-BRANCH', 'name' => 'Duplicate Phone Branch',
            'phone' => '01700000022', 'address' => 'Duplicate phone branch address', 'is_active' => true,
        ]);
        $user = User::query()->create([
            'name' => 'Duplicate Phone Admin', 'email' => 'duplicate-phone-admin@example.test', 'password' => 'test-password',
            'is_active' => true, 'is_super_admin' => true,
        ]);
        Student::query()->create([
            'institute_id' => $institute->id,
            'admission_branch_id' => $branch->id,
            'student_code' => 'LEGACY-DUPLICATE-PHONE',
            'admission_date' => now()->toDateString(),
            'full_name' => 'Existing Student',
            'phone' => '01912345678',
            'alternative_phone' => '+880 1812345678',
            'phone_numbers' => ['01912345678', '+880 1812345678'],
            'status' => 'active',
        ]);

        $this->actingAs($user)->postJson('/api/v1/student/admission', [
            'admission_branch_id' => $branch->id,
            'full_name' => 'Duplicate Alternate Student',
            'phone_numbers' => ['01712345678', '01812345678'],
        ])->assertUnprocessable()->assertJsonValidationErrors('phone_numbers.1');

        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_student_admission_creates_and_links_a_custom_medical_college(): void
    {
        $institute = Institute::query()->create([
            'code' => 'CUSTOM-COLLEGE-INSTITUTE', 'name' => 'Custom College Institute', 'phone' => '01700000031',
            'email' => 'custom-college@example.test', 'address' => 'Custom college address', 'is_active' => true,
        ]);
        $branch = Branch::query()->create([
            'institute_id' => $institute->id, 'code' => 'CUSTOM-COLLEGE-BRANCH', 'name' => 'Custom College Branch',
            'phone' => '01700000032', 'address' => 'Custom college branch address', 'is_active' => true,
        ]);
        $user = User::query()->create([
            'name' => 'Custom College Admin', 'email' => 'custom-college-admin@example.test', 'password' => 'test-password',
            'is_active' => true, 'is_super_admin' => true,
        ]);

        $response = $this->actingAs($user)->postJson('/api/v1/student/admission', [
            'admission_branch_id' => $branch->id,
            'full_name' => 'Custom College Student',
            'phone_numbers' => ['01712345678'],
            'medical_college_name' => 'Northern Clinical College',
        ])->assertCreated();

        $college = \App\Models\Academy\MedicalCollege::query()->where('name', 'Northern Clinical College')->firstOrFail();
        $this->assertSame('Bangladesh', $college->country);
        $this->assertDatabaseHas('students', [
            'student_code' => 'stu01712345678',
            'medical_college_id' => $college->id,
        ]);
    }
}
