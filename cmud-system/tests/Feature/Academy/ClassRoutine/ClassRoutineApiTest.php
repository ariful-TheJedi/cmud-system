<?php

namespace Tests\Feature\Academy\ClassRoutine;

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
