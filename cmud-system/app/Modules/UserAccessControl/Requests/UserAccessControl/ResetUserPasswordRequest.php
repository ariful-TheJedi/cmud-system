<?php

namespace App\Modules\UserAccessControl\Requests\UserAccessControl;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/** Validate an administrator-assigned replacement password separately from access edits. */
class ResetUserPasswordRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return $this->user()->is_active && $this->user()->is_super_admin;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['password' => $this->passwordRules()];
    }
}
