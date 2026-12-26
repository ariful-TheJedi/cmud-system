<?php

namespace Database\Seeders\Development;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;

/** Seed repeatable weekly routine examples for previewing draft and published records. */
class ClassRoutineDemoSeeder extends Seeder
{
    private const SEEDED_AT = '2026-11-01 09:00:00';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Class routine demo data may only be seeded in local or testing environments.');
        }

        if (! Schema::hasTable('class_routines')) {
            throw new RuntimeException('The class_routines table is missing. Run the class routine migration before seeding demo data.');
        }

        $instituteId = DB::table('institutes')->where('code', 'CMUD-DEV-CORE')->value('id');
        $userId = DB::table('users')->where('email', 'core.operator@example.invalid')->value('id');
        if ($instituteId === null || $userId === null) {
            throw new RuntimeException('Seed the Core development institute and operator before class routine demo data.');
        }

        $weekStart = CarbonImmutable::now()->startOfWeek(CarbonInterface::MONDAY);
        $routines = [
            [
                'name' => 'CMU routine · Certificate in Medical Ultrasound',
                'routine_type' => 'course',
                'status' => 'published',
                'entries' => [
                    $this->entry(920101, $weekStart, 'course', 'Certificate in Medical Ultrasound', 'Ultrasound physics and instrumentation', '201', '09:00', '10:30', 'Dr. Farhana Islam', 'Ultrasound Lab', '11:00', '12:30', 'Dr. Farhana Islam', 'Abdominal scan practice'),
                    $this->entry(920102, $weekStart->addDays(3), 'course', 'Certificate in Medical Ultrasound', 'Abdominal sonography', '201', '09:00', '10:30', 'Dr. Mahmud Hasan', 'Ultrasound Lab', '11:00', '12:30', 'Dr. Mahmud Hasan', 'Liver and gallbladder scanning'),
                ],
            ],
            [
                'name' => 'CMU draft · Certificate in Medical Ultrasound',
                'routine_type' => 'course',
                'status' => 'draft',
                'entries' => [
                    $this->entry(920103, $weekStart->addDays(1), 'course', 'Certificate in Medical Ultrasound', 'Obstetric ultrasound: first trimester', '201', '09:30', '11:00', 'Dr. Farhana Islam', 'Ultrasound Lab', '11:30', '13:00', 'Dr. Farhana Islam', 'First trimester scan practice'),
                    $this->entry(920104, $weekStart->addDays(4), 'course', 'Certificate in Medical Ultrasound', 'Small parts and thyroid imaging', '201', '10:00', '11:30', 'Dr. Mahmud Hasan', 'Ultrasound Lab', '12:00', '13:30', 'Dr. Mahmud Hasan', 'Thyroid scan practice'),
                ],
            ],
            [
                'name' => 'All courses weekly routine',
                'routine_type' => 'all_classes',
                'status' => 'published',
                'entries' => [
                    $this->entry(920201, $weekStart->addDays(2), 'all_classes', 'Diploma in Medical Technology', 'Patient care fundamentals', '105', '10:00', '11:30', 'Nusrat Jahan', 'Skills Lab', '12:00', '13:00', 'Nusrat Jahan', 'Vital signs practice'),
                    $this->entry(920202, $weekStart->addDays(5), 'all_classes', 'Diploma in Medical Technology', 'Clinical laboratory safety', '105', '09:00', '10:00', 'Rezaul Karim', 'Laboratory 2', '10:30', '12:00', 'Rezaul Karim', ''),
                ],
            ],
            [
                'name' => 'All courses draft routine',
                'routine_type' => 'all_classes',
                'status' => 'draft',
                'entries' => [
                    $this->entry(920203, $weekStart, 'all_classes', 'Certificate in Patient Care', 'Specimen collection and handling', '105', '14:00', '15:00', 'Nusrat Jahan', 'Laboratory 1', '15:30', '17:00', 'Nusrat Jahan', ''),
                    $this->entry(920204, $weekStart->addDays(3), 'all_classes', 'Certificate in Emergency Care', 'Basic life support skills', 'Auditorium', '09:00', '10:00', 'Rezaul Karim', 'Skills Lab', '10:30', '12:00', 'Rezaul Karim', 'Training manikin'),
                ],
            ],
        ];

        foreach ($routines as $routine) {
            $identity = [
                'institute_id' => (int) $instituteId,
                'start_date' => $weekStart->toDateString(),
                'routine_type' => $routine['routine_type'],
                'status' => $routine['status'],
            ];
            $existingCreatedAt = DB::table('class_routines')->where($identity)->value('created_at');
            $timestamp = self::SEEDED_AT;

            DB::table('class_routines')->updateOrInsert($identity, [
                'created_by' => (int) $userId,
                'name' => $routine['name'],
                'entries' => json_encode($routine['entries'], JSON_THROW_ON_ERROR),
                'published_at' => $routine['status'] === 'published' ? $timestamp : null,
                'created_at' => $existingCreatedAt ?? $timestamp,
                'updated_at' => $timestamp,
            ]);
        }
    }

    /** Make a complete sample class session with optional theory and practical details. */
    private function entry(
        int $id,
        CarbonImmutable $date,
        string $routineType,
        string $courseName,
        string $topic,
        string $theoryRoom,
        string $theoryStart,
        string $theoryEnd,
        string $theoryTeacher,
        string $practicalRoom,
        string $practicalStart,
        string $practicalEnd,
        string $practicalTeacher,
        string $patient,
    ): array {
        return [
            'id' => $id,
            'date' => $date->toDateString(),
            'routine_type' => $routineType,
            'course_name' => $courseName,
            'class_topic' => $topic,
            'theory' => [
                'room_number' => $theoryRoom,
                'start_time' => $theoryStart,
                'end_time' => $theoryEnd,
                'teacher' => $theoryTeacher,
                'patient' => '',
            ],
            'practical' => [
                'room_number' => $practicalRoom,
                'start_time' => $practicalStart,
                'end_time' => $practicalEnd,
                'teacher' => $practicalTeacher,
                'patient' => $patient,
            ],
        ];
    }
}
