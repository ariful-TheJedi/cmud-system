<?php

namespace Tests\Feature\Academy;

use App\Models\Academy\Student;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentListApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_list_returns_records_and_filter_options_for_the_registry_page(): void
    {
        $institute = Institute::query()->create([
            'code' => 'LIST-INSTITUTE',
            'name' => 'List Test Institute',
            'phone' => '01700000011',
            'email' => 'list-institute@example.test',
            'address' => 'Test address',
            'is_active' => true,
        ]);

        $branch = Branch::query()->create([
            'institute_id' => $institute->id,
            'code' => 'LIST-BRANCH',
            'name' => 'List Test Branch',
            'phone' => '01700000012',
            'address' => 'Branch address',
            'is_active' => true,
        ]);

        Student::query()->create([
            'institute_id' => $institute->id,
            'admission_branch_id' => $branch->id,
            'student_code' => 'STU-01712345678',
            'admission_date' => '2026-11-01',
            'full_name' => 'Registry Test Student',
            'phone' => '01712345678',
            'phone_numbers' => ['01712345678'],
            'status' => 'active',
        ]);
        $this->actingAs(User::query()->create([
            'name' => 'Student List Admin', 'email' => 'student-list-admin@example.test',
            'password' => 'password', 'is_active' => true, 'is_super_admin' => true,
        ]));

        $response = $this->getJson('/api/v1/students?page=1&per_page=15&include_filters=1&sort_by=created_at&sort_direction=desc');
        $response
            ->assertOk()
            ->assertJsonPath('data.0.student_code', 'STU-01712345678')
            ->assertJsonPath('data.0.full_name', 'Registry Test Student')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('filters.branches.0.id', $branch->id)
            ->assertJsonPath('filters.branches.0.name', 'List Test Branch');

        $this->getJson('/api/v1/students?search=01712345678')
            ->assertOk()
            ->assertJsonPath('data.0.student_code', 'STU-01712345678');
    }

    public function test_student_detail_includes_notes_saved_during_admission(): void
    {
        $institute = Institute::query()->create([
            'code' => 'NOTES-INSTITUTE', 'name' => 'Notes Test Institute', 'phone' => '01700000021',
            'email' => 'notes-institute@example.test', 'address' => 'Test address', 'is_active' => true,
        ]);
        $branch = Branch::query()->create([
            'institute_id' => $institute->id, 'code' => 'NOTES-BRANCH', 'name' => 'Notes Test Branch',
            'phone' => '01700000022', 'address' => 'Branch address', 'is_active' => true,
        ]);
        $student = Student::query()->create([
            'institute_id' => $institute->id,
            'admission_branch_id' => $branch->id,
            'student_code' => 'STU-01712340000',
            'admission_date' => '2026-11-01',
            'full_name' => 'Student With Admission Notes',
            'phone' => '01712340000',
            'phone_numbers' => ['01712340000'],
            'status' => 'active',
            'notes' => 'Needs the weekend class schedule.',
            'is_admu' => true,
        ]);
        $this->actingAs(User::query()->create([
            'name' => 'Notes Viewer', 'email' => 'notes-viewer@example.test',
            'password' => 'password', 'is_active' => true, 'is_super_admin' => true,
        ]));

        $this->getJson('/api/v1/students/'.$student->student_code)
            ->assertOk()
            ->assertJsonPath('data.notes', 'Needs the weekend class schedule.')
            ->assertJsonPath('data.is_admu', true);

        $this->putJson('/api/v1/student/'.$student->student_code.'/edit', [
            'full_name' => $student->full_name,
            'admission_branch_id' => $branch->id,
            'phone_numbers' => [$student->phone],
            'father_name' => null,
            'mother_name' => null,
            'date_of_birth' => null,
            'gender' => null,
            'email' => null,
            'present_address' => null,
            'permanent_address' => null,
            'admission_date' => '2026-11-01',
            'qualification' => null,
            'graduation_year' => null,
            'bmdc_number' => null,
            'is_admu' => false,
        ])->assertOk()->assertJsonPath('data.is_admu', false);
    }
}
