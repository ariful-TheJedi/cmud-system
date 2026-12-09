<?php

namespace Tests\Feature\Academy\ClassRoutine;

use App\Models\Institute\Institute;
use App\Models\Security\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\Development\ClassRoutineDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassRoutineDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_development_seeder_creates_four_repeatable_routine_examples(): void
    {
        $institute = Institute::query()->create([
            'code' => 'CMUD-DEV-CORE',
            'name' => 'Core Development Institute',
            'phone' => '01700001001',
            'email' => 'core-institute@example.test',
            'address' => 'Development address',
        ]);
        $user = User::query()->create([
            'name' => 'Core Development Operator',
            'email' => 'core.operator@example.invalid',
            'password' => 'test-password',
            'is_active' => true,
        ]);

        $this->seed(ClassRoutineDemoSeeder::class);
        $this->seed(ClassRoutineDemoSeeder::class);

        $this->assertDatabaseCount('class_routines', 4);
        $this->assertDatabaseHas('class_routines', [
            'institute_id' => $institute->id,
            'created_by' => $user->id,
            'start_date' => CarbonImmutable::now()->startOfWeek(CarbonInterface::MONDAY)->toDateString(),
            'routine_type' => 'course',
            'status' => 'published',
        ]);
        $this->assertDatabaseHas('class_routines', [
            'institute_id' => $institute->id,
            'routine_type' => 'all_classes',
            'status' => 'draft',
        ]);
    }
}
