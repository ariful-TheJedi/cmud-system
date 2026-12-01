<?php

namespace App\Modules\Academy\Requests;

use App\Models\Academy\Teacher;
use App\Modules\Institute\Policies\SingleInstitutePolicy;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TeacherRequest extends FormRequest
{
    /** Read regular teacher fields from the multipart JSON payload. */
    public function validationData(): array
    {
        $encodedPayload = $this->input('data');
        $decodedPayload = is_string($encodedPayload) ? json_decode($encodedPayload, true) : null;
        $payload = is_array($decodedPayload)
            ? $decodedPayload
            : (is_array($this->input('data')) ? $this->input('data') : $this->all());
        unset($payload['data']);
        $data = [...$payload, ...$this->allFiles()];

        if (! array_key_exists('institute_id', $data)) {
            $data['institute_id'] = app(InstituteProfile::class)->id();
        }

        return $data;
    }

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $routeTeacher = $this->route('teacher');
        $teacher = $routeTeacher instanceof Teacher ? $routeTeacher : null;
        $required = $this->isMethod('post') ? 'required' : 'sometimes';
        $singleInstituteId = app(SingleInstitutePolicy::class)->currentId();

        return [
            'institute_id' => [$required, 'integer', 'exists:institutes,id', Rule::in($singleInstituteId === null ? [] : [$singleInstituteId])],
            'stuff_id' => ['sometimes', 'nullable', 'integer', 'exists:stuff,id'],
            'teacher_code' => [$required, 'string', 'max:255', Rule::unique('teachers', 'teacher_code')->ignore($teacher?->id)],
            'full_name' => [$required, 'string', 'max:255'],
            'phone' => [$required, 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'qualification' => ['sometimes', 'nullable', 'string'],
            'specialization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'designation' => ['sometimes', 'nullable', 'string', 'max:255'],
            'organization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bmdc_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string'],
            'photo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'subject_assignments' => ['sometimes', 'array'],
            'subject_assignments.*.subject_id' => ['required', 'integer', 'distinct', 'exists:subjects,id'],
            'subject_assignments.*.teaching_role' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subject_assignments.*.is_active' => ['sometimes', 'boolean'],
            'subject_assignments.*.notes' => ['sometimes', 'nullable', 'string'],
            'branch_ids' => ['sometimes', 'array'],
            'branch_ids.*' => ['integer', 'distinct', 'exists:branches,id'],
        ];
    }
}
