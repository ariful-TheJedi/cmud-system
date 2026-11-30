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
            'student_code' => 'STU-TEST-0001',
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
        $this->assertStringStartsWith('STU-', $studentCode);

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
}
