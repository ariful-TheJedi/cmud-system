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

        $studentCode = 'STU-'.$phoneDigits;
        $existingStudent = Student::query()
            ->where(function ($query) use ($studentCode, $phone): void {
                $query->where('student_code', $studentCode)
                    ->orWhere('phone', $phone);
            })
            ->when($exceptStudentId !== null, fn ($query) => $query->where('id', '<>', $exceptStudentId))
            ->exists();

        if ($existingStudent) {
            throw ValidationException::withMessages([
                'phone_numbers.0' => 'This phone number is already assigned to another student.',
            ]);
        }

        return $studentCode;
    }
}
