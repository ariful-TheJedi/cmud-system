<?php

namespace App\Modules\UserAccessControl\Requests\UserAccessControl;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Allow only administrative access fields; personal identity belongs to self-service. */
class UpdateUserAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_active && $this->user()->is_super_admin;
    }

    /** @return array<string, array<int, string|object>> */
    public function rules(): array
    {
        return [
            'designation' => ['present', 'nullable', 'string', 'max:100'],
            'branch_access_mode' => ['required', Rule::in(['assigned', 'all'])],
            'branch_ids' => ['present', 'array', 'list', 'max:1000'],
            'branch_ids.*' => ['integer', 'distinct', Rule::exists('branches', 'id')],
            'permission_keys' => ['present', 'array', 'list', 'max:1000'],
            'permission_keys.*' => ['string', 'distinct', 'max:255'],
            'access_version' => ['required', 'string', 'size:64'],
            ...array_fill_keys(['name', 'email', 'phone', 'photo', 'photo_path', 'avatar', 'password', 'password_confirmation', 'is_super_admin', 'is_active', 'branch_id', 'permission_group_id', 'permissions', 'permission_ids'], ['prohibited']),
        ];
    }
}
