<?php

namespace App\Modules\UserAccessControl\Requests\UserAccessControl;

/** Employee provisioning obeys the same no-access contract as standalone users. */
class CreateUserFromStuffRequest extends CreateUserRequest
{
    protected function prepareForValidation(): void {}

    /** @return array<string, array<int, string|object>> */
    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), array_flip(['name', 'email'])),
            'stuff_id' => ['required', 'integer', 'exists:stuff,id'],
            'name' => ['prohibited'], 'email' => ['prohibited'],
        ];
    }
}
