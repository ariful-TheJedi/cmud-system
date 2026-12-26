<?php

namespace App\Modules\Institute\ClassRoom\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Validate optional room list filters. */
class IndexClassRoomRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'is_active' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'string', 'max:255'],
        ];
    }
}
