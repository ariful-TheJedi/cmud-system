<?php

namespace App\Modules\Academy\Requests;

use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentAdmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $instituteId = app(InstituteProfile::class)->id();

        return [
            'admission_branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('institute_id', $instituteId ?? 0)
                    ->where('is_active', true),
            ],
            'admission_date' => ['nullable', 'date'],
            'full_name' => ['required', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:50'],
            'phone_numbers' => ['required_without:phone', 'array', 'min:1', 'max:2'],
            'phone_numbers.*' => ['required', 'string', 'regex:/^01[3-9][0-9]{8}$/', 'distinct'],
            'phone' => ['required_without:phone_numbers', 'string', 'regex:/^01[3-9][0-9]{8}$/'],
            'alternative_phone' => ['nullable', 'string', 'regex:/^01[3-9][0-9]{8}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'present_address' => ['nullable', 'string'],
            'permanent_address' => ['nullable', 'string'],
            'medical_college_id' => ['nullable', 'integer', 'exists:medical_colleges,id'],
            'medical_college_name' => ['nullable', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'graduation_year' => ['nullable', 'integer', 'between:1900,2100'],
            'bmdc_number' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'is_admu' => ['sometimes', 'boolean'],
        ];
    }
}
