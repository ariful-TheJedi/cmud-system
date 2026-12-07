<?php

namespace App\Modules\UserAccessControl\Requests\UserAccessControl;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create a user with an admin-assigned password; access grants remain a separate workflow. */
class CreateUserRequest extends FormRequest
{
    use PasswordValidationRules;

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => is_string($this->name) ? trim($this->name) : $this->name, 'email' => is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email]);
    }

    public function authorize(): bool
    {
        return $this->user()->is_active && $this->user()->is_super_admin;
    }

    /** @return array<string, array<int, string|object>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => $this->passwordRules(),
            ...array_fill_keys(['designation', 'branch_id', 'branch_ids', 'branch_access_mode', 'permission_ids', 'permission_keys', 'permissions', 'is_super_admin', 'is_active', 'photo', 'photo_path', 'phone', 'permission_group_id'], ['prohibited']),
        ];
    }
}
