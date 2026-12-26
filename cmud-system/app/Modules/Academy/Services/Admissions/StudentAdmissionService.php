<?php

namespace App\Modules\Academy\Services\Admissions;

use App\Models\Academy\Student;
use App\Models\Academy\MedicalCollege;
use App\Models\Institute\Branch;
use App\Modules\Academy\Services\Students\StudentIdentifierService;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentAdmissionService
{
    public function __construct(
        private readonly InstituteProfile $instituteProfile,
        private readonly StudentIdentifierService $studentIdentifiers,
    ) {}

    /** Create only the student identity; course enrollment is a separate workflow. */
    public function admit(array $data): Student
    {
        return DB::transaction(function () use ($data): Student {
            $branch = Branch::query()->findOrFail((int) $data['admission_branch_id']);
            $instituteId = $this->instituteProfile->requireCurrent()->id;

            if (! $branch->is_active || (int) $branch->institute_id !== (int) $instituteId) {
                throw ValidationException::withMessages([
                    'admission_branch_id' => 'Choose an active branch of the configured institute.',
                ]);
            }

            $admissionDate = Carbon::parse($data['admission_date'] ?? now()->toDateString());
            $phoneNumbers = array_values(array_unique($data['phone_numbers'] ?? array_filter([
                $data['phone'] ?? null,
                $data['alternative_phone'] ?? null,
            ])));

            // Check every supplied phone so alternates cannot duplicate another student's identity.
            foreach ($phoneNumbers as $index => $phoneNumber) {
                $this->studentIdentifiers->assertPhoneAvailable((string) $phoneNumber, 'phone_numbers.'.$index);
            }

            $medicalCollegeId = $this->resolveMedicalCollegeId($data);

            $studentFields = array_intersect_key($data, array_flip([
                'admission_branch_id', 'full_name', 'father_name', 'mother_name',
                'date_of_birth', 'gender', 'email', 'present_address',
                'permanent_address', 'qualification', 'graduation_year',
                'bmdc_number', 'notes',
            ]));

            $student = Student::query()->create([
                ...$studentFields,
                'medical_college_id' => $medicalCollegeId,
                'institute_id' => $instituteId,
                'student_code' => $this->studentIdentifiers->fromPhone($phoneNumbers[0]),
                'admission_date' => $admissionDate,
                'phone' => $phoneNumbers[0],
                'alternative_phone' => $phoneNumbers[1] ?? null,
                'phone_numbers' => $phoneNumbers,
                'is_admu' => (bool) ($data['is_admu'] ?? false),
                'status' => 'active',
            ]);

            return $student;
        });
    }

    /** Link a listed college or create/reuse a custom college name entered at admission. */
    private function resolveMedicalCollegeId(array $data): ?int
    {
        $collegeName = trim((string) ($data['medical_college_name'] ?? ''));
        $collegeId = $data['medical_college_id'] ?? null;

        if ($collegeName === '') {
            return $collegeId === null ? null : (int) $collegeId;
        }

        if ($collegeId !== null) {
            throw ValidationException::withMessages([
                'medical_college_name' => 'Choose a listed college or enter a new college name, not both.',
            ]);
        }

        $college = MedicalCollege::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($collegeName)])
            ->first();

        if ($college === null) {
            $college = MedicalCollege::query()->create([
                'name' => $collegeName,
                'country' => 'Bangladesh',
                'is_active' => true,
            ]);
        }

        return (int) $college->id;
    }

}
