<?php

namespace App\Modules\Institute\ClassRoom\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate room identity, branch placement, seating, and recorded machine details. */
abstract class ClassRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $roomId = $this->route('classRoom');
        $branchId = $this->input('branch_id');
        $codeRule = Rule::unique('rooms', 'code')->where(fn ($query) => $query->where('branch_id', $branchId));
        if (is_numeric($roomId)) {
            $codeRule->ignore((int) $roomId);
        }

        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'code' => ['required', 'string', 'max:100', $codeRule],
            'name' => ['required', 'string', 'max:255'],
            'room_type' => ['required', 'string', 'max:100'],
            'floor' => ['nullable', 'string', 'max:100'],
            'capacity' => ['required', 'integer', 'min:1'],
            'seat_count' => ['required', 'integer', 'min:0', 'lte:capacity'],
            'description' => ['nullable', 'string', 'max:5000'],
            'note' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'machines' => ['sometimes', 'array', 'max:100'],
            'machines.*.name' => ['required', 'string', 'max:255'],
            'machines.*.quantity' => ['required', 'integer', 'min:1'],
            'machines.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
