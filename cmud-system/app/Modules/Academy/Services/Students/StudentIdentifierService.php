<?php

namespace App\Modules\Academy\Services\Students;

use App\Models\Academy\Student;
use Illuminate\Validation\ValidationException;

class StudentIdentifierService
{
    /** Build the visible student identifier from the primary phone number. */
    public function fromPhone(string $phone, ?int $exceptStudentId = null): string
    {
        $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($phoneDigits === '') {
            throw ValidationException::withMessages([
                'phone_numbers.0' => 'Enter a valid phone number to create the student ID.',
            ]);
        }

        $this->assertPhoneAvailable($phone, 'phone_numbers.0', $exceptStudentId);

        return 'stu'.$phoneDigits;
    }

    /** Reject phones already saved in a student's primary, alternate, or JSON phone fields. */
    public function assertPhoneAvailable(string $phone, string $field, ?int $exceptStudentId = null): void
    {
        if ((preg_replace('/\D+/', '', $phone) ?? '') === '') {
            throw ValidationException::withMessages([
                $field => 'Enter a valid phone number.',
            ]);
        }

        if ($this->phoneIsTaken($phone, $exceptStudentId)) {
            throw ValidationException::withMessages([
                $field => 'This phone number is already assigned to another student.',
            ]);
        }
    }

    /** Check whether a phone is already saved in any student phone field. */
    public function phoneIsTaken(string $phone, ?int $exceptStudentId = null): bool
    {
        $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($phoneDigits === '') {
            return false;
        }

        $studentCode = 'stu'.$phoneDigits;
        $legacyStudentCode = 'STU-'.$phoneDigits;
        $countryCodeDigits = '880'.substr($phoneDigits, 1);
        $possibleCodes = [$studentCode, $legacyStudentCode, 'stu'.$countryCodeDigits, 'STU-'.$countryCodeDigits];
        // Match a short phone suffix in SQL, then normalize candidates in PHP for cross-database support.
        $pattern = '%'.substr($phoneDigits, -7).'%';
        $candidates = Student::query()
            ->where(function ($query) use ($pattern, $possibleCodes): void {
                $query->where('phone', 'like', $pattern)
                    ->orWhere('alternative_phone', 'like', $pattern)
                    ->orWhereRaw('CAST(phone_numbers AS TEXT) LIKE ?', [$pattern])
                    ->orWhereIn('student_code', $possibleCodes);
            })
            ->when($exceptStudentId !== null, fn ($query) => $query->where('id', '<>', $exceptStudentId))
            ->get(['id', 'student_code', 'phone', 'alternative_phone', 'phone_numbers']);

        return $candidates->contains(function (Student $student) use ($phoneDigits, $countryCodeDigits, $possibleCodes): bool {
            if (in_array($student->student_code, $possibleCodes, true)) {
                return true;
            }

            $phones = [
                $student->phone,
                $student->alternative_phone,
                ...$this->phoneNumberList($student->phone_numbers),
            ];

            foreach ($phones as $storedPhone) {
                $storedDigits = preg_replace('/\D+/', '', (string) $storedPhone) ?? '';
                if (in_array($storedDigits, [$phoneDigits, $countryCodeDigits], true)) {
                    return true;
                }
            }

            return false;
        });
    }

    /** Normalize the JSON phone array returned by different database drivers. */
    private function phoneNumberList(mixed $phoneNumbers): array
    {
        if (is_array($phoneNumbers)) {
            return $phoneNumbers;
        }

        if (! is_string($phoneNumbers) || $phoneNumbers === '') {
            return [];
        }

        $decoded = json_decode($phoneNumbers, true);

        return is_array($decoded) ? $decoded : [];
    }
}
