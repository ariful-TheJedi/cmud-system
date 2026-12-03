<?php

namespace Database\Seeders\Development;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/** Seed fictional standalone student records for phone-based admission searches. */
class UnenrolledPhoneIdentityStudentsSeeder extends Seeder
{
    use UsesCoreSeedData;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Development student records may only be seeded in local or testing environments.');
        }

        $instituteId = DB::table('institutes')->where('code', 'CMUD-DEV-CORE')->value('id');
        $branchId = $instituteId === null
            ? null
            : DB::table('branches')->where('institute_id', $instituteId)->where('code', 'DEV-BR-DHAKA')->value('id');

        if ($instituteId === null || $branchId === null) {
            throw new RuntimeException('Missing CMUD-DEV-CORE or DEV-BR-DHAKA. Run the Institute foundation seeder first.');
        }

        DB::transaction(function () use ($instituteId, $branchId): void {
            foreach ([
                ['phone' => '01790001001', 'name' => 'Nusrat Jahan'],
                ['phone' => '01890001002', 'name' => 'Farhan Ahmed'],
                ['phone' => '01990001003', 'name' => 'Tasnim Rahman'],
            ] as $index => $student) {
                $this->saveRow('students', ['student_code' => 'stu'.$student['phone']], [
                    'institute_id' => $instituteId,
                    'admission_branch_id' => $branchId,
                    'admission_date' => '2026-12-01',
                    'full_name' => $student['name'],
                    'father_name' => 'Demo Guardian '.($index + 1),
                    'mother_name' => 'Demo Parent '.($index + 1),
                    'date_of_birth' => '199'.($index + 1).'-0'.($index + 1).'-1'.($index + 1),
                    'gender' => ['female', 'male', 'female'][$index],
                    'phone' => $student['phone'],
                    'alternative_phone' => null,
                    'phone_numbers' => json_encode([$student['phone']]),
                    'email' => 'phone-search-student-'.($index + 1).'@example.invalid',
                    'present_address' => 'Fictional Demo Road, Dhaka',
                    'permanent_address' => 'Fictional Sample Village, Bangladesh',
                    'medical_college_id' => null,
                    'qualification' => 'Fictional development sample',
                    'graduation_year' => 2022 + $index,
                    'bmdc_number' => null,
                    'photo_path' => null,
                    'documents' => json_encode([]),
                    'status' => 'active',
                    'notes' => $this->scenarioNote('SD-ACA-PHONE-001-'.$student['phone'], 'Standalone fictional student for phone identity search.'),
                ]);
            }
        });
    }
}
