<?php

namespace Tests\Feature\Academy\ClassRoutine;

use App\Models\Academy\Subject;
use App\Models\Academy\Teacher;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassRoutineApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Institute::query()->create([
            'code' => 'ROUTINE-TEST',
            'name' => 'Routine Test Institute',
            'phone' => '01700001001',
            'email' => 'routine-test@example.test',
            'address' => 'Test address',
        ]);
        $this->user = User::query()->create([
            'name' => 'Routine Test User',
            'email' => 'routine-user@example.test',
            'password' => 'test-password',
            'is_active' => true,
        ]);
        $this->actingAs($this->user);
    }

    public function test_user_can_create_list_read_update_and_delete_a_weekly_routine(): void
    {
        $this->postJson('/api/v1/class-routines', $this->routinePayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.routine_type', 'course')
            ->assertJsonPath('data.entries.0.theory.teacher', 'Dr. Farhana Islam');

        $routineId = (int) $this->getJson('/api/v1/class-routines?start_date=2026-12-07&status=draft')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->json('data.0.id');

        $this->getJson('/api/v1/class-routines/'.$routineId)
            ->assertOk()
            ->assertJsonPath('data.name', 'CMU Weekly Routine');

        $this->putJson('/api/v1/class-routines/'.$routineId, [
            ...$this->routinePayload(),
            'name' => 'Updated CMU Weekly Routine',
            'status' => 'published',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated CMU Weekly Routine')
            ->assertJsonPath('data.status', 'published')
            ->assertJsonStructure(['data' => ['published_at']]);

        $this->deleteJson('/api/v1/class-routines/'.$routineId)->assertNoContent();
        $this->assertDatabaseMissing('class_routines', ['id' => $routineId]);
    }

    public function test_routine_validation_rejects_invalid_status_and_sessions_outside_the_week(): void
    {
        $this->postJson('/api/v1/class-routines', [
            ...$this->routinePayload(),
            'status' => 'archived',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->postJson('/api/v1/class-routines', [
            ...$this->routinePayload(),
            'entries' => [[
                ...$this->routinePayload()['entries'][0],
                'date' => '2026-12-14',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors('entries.0.date');
    }

    public function test_class_routine_api_requires_an_authenticated_user(): void
    {
        auth()->logout();

        $this->getJson('/api/v1/class-routines')->assertUnauthorized();
        $this->getJson('/api/v1/class-routines/options')->assertUnauthorized();
    }

    public function test_teacher_choices_include_only_active_teachers_in_accessible_branches(): void
    {
        $institute = Institute::query()->firstOrFail();
        $branch = Branch::query()->create([
            'institute_id' => $institute->id, 'code' => 'ROUTINE-BRANCH',
            'name' => 'Accessible branch', 'is_active' => true,
            'phone' => '01700001005', 'email' => 'routine-branch@example.test', 'address' => 'Test address',
        ]);
        $branch->users()->attach($this->user->id);

        foreach (['Available teacher', 'Inactive teacher', 'Unassigned teacher'] as $index => $name) {
            $teacher = Teacher::query()->create([
                'institute_id' => $institute->id,
                'teacher_code' => 'ROUTINE-TEACHER-'.$index,
                'full_name' => $name, 'phone' => '0170000100'.$index,
                'is_active' => $name !== 'Inactive teacher',
            ]);
            if ($name !== 'Unassigned teacher') {
                $teacher->branches()->attach($branch->id);
            }
        }

        $this->getJson('/api/v1/class-routines/options')->assertOk()
            ->assertExactJson(['data' => ['modules' => [], 'teachers' => [
                ['value' => 'Available teacher', 'label' => 'Available teacher', 'modules' => []],
            ]]]);
    }

    public function test_module_choices_include_active_modules_in_alphabetical_order(): void
    {
        foreach (['Ultrasound basics', 'Inactive module', 'Anatomy'] as $index => $name) {
            Subject::query()->create([
                'code' => 'ROUTINE-MODULE-'.$index,
                'name' => $name,
                'is_active' => $name !== 'Inactive module',
            ]);
        }

        $this->getJson('/api/v1/class-routines/options')->assertOk()
            ->assertJsonPath('data.modules', [
                ['value' => 'Anatomy', 'label' => 'Anatomy'],
                ['value' => 'Ultrasound basics', 'label' => 'Ultrasound basics'],
            ]);

        $payload = $this->routinePayload();
        $payload['entries'][0]['class_topic'] = 'Anatomy';
        $this->postJson('/api/v1/class-routines', $payload)->assertCreated()
            ->assertJsonPath('data.entries.0.class_topic', 'Anatomy');
    }

    public function test_each_teacher_has_only_their_active_assigned_modules(): void
    {
        $this->user->forceFill(['branch_access_mode' => 'all'])->save();
        $institute = Institute::query()->firstOrFail();
        $teachers = [];
        foreach (['Teacher A', 'Teacher B'] as $index => $name) {
            $teachers[] = Teacher::query()->create([
                'institute_id' => $institute->id, 'teacher_code' => 'ASSIGNED-TEACHER-'.$index,
                'full_name' => $name, 'phone' => '0170000200'.$index, 'is_active' => true,
            ]);
        }
        $modules = [];
        foreach (['Ultrasound', 'Anatomy', 'Inactive assignment', 'Inactive module', 'Other teacher module', 'Unassigned module'] as $index => $name) {
            $modules[$name] = Subject::query()->create([
                'code' => 'ASSIGNED-MODULE-'.$index, 'name' => $name,
                'is_active' => $name !== 'Inactive module',
            ]);
        }
        foreach (['Ultrasound', 'Anatomy', 'Inactive assignment', 'Inactive module'] as $name) {
            $teachers[0]->subjects()->attach($modules[$name]->id, ['is_active' => $name !== 'Inactive assignment']);
        }
        $teachers[1]->subjects()->attach($modules['Other teacher module']->id, ['is_active' => true]);

        $this->getJson('/api/v1/class-routines/options')->assertOk()
            ->assertJsonPath('data.teachers.0.modules', [
                ['value' => 'Anatomy', 'label' => 'Anatomy'],
                ['value' => 'Ultrasound', 'label' => 'Ultrasound'],
            ])
            ->assertJsonPath('data.teachers.1.modules', [
                ['value' => 'Other teacher module', 'label' => 'Other teacher module'],
            ]);
    }

    public function test_theory_and_practical_portions_can_be_saved_as_null(): void
    {
        $payload = $this->routinePayload();
        $payload['entries'][0]['theory'] = null;
        $payload['entries'][0]['practical'] = null;

        $this->postJson('/api/v1/class-routines', $payload)
            ->assertCreated()
            ->assertJsonPath('data.entries.0.theory.room_number', '')
            ->assertJsonPath('data.entries.0.practical.teacher', '');
    }

    /** Build one complete sample session for request-level CRUD coverage. */
    private function routinePayload(): array
    {
        return [
            'name' => 'CMU Weekly Routine',
            'routine_type' => 'course',
            'status' => 'draft',
            'start_date' => '2026-12-07',
            'entries' => [[
                'id' => 9201,
                'date' => '2026-12-09',
                'routine_type' => 'course',
                'course_name' => 'Certificate in Medical Ultrasound',
                'class_topic' => 'Patient care fundamentals',
                'theory' => [
                    'room_number' => '201', 'start_time' => '09:00', 'end_time' => '10:30',
                    'teacher' => 'Dr. Farhana Islam', 'patient' => '',
                ],
                'practical' => [
                    'room_number' => 'Ultrasound Lab', 'start_time' => '11:00', 'end_time' => '12:30',
                    'teacher' => 'Dr. Farhana Islam', 'patient' => 'Abdominal scan practice',
                ],
            ]],
        ];
    }
}
