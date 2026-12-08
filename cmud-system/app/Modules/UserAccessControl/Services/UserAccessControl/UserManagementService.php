<?php

namespace App\Modules\UserAccessControl\Services\UserAccessControl;

use App\Models\Institute\Stuff;
use App\Models\Security\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Provision identity independently of designation, permissions, and branches. */
class UserManagementService
{
    public function __construct(private readonly UserAccessService $access) {}

    /** @return array<int, array<string, mixed>> */
    public function eligibleEmployees(): array
    {
        return Stuff::query()->whereNull('user_id')->whereNotNull('email')->where('email', '<>', '')
            ->orderBy('full_name')->get(['id', 'full_name', 'email', 'stuff_code'])->toArray();
    }

    /** @param array{name: string, email: string, password: string} $data
     * @param  array{ip_address?: string|null, user_agent?: string|null}  $context
     */
    public function createStandalone(User $actor, array $data, array $context): User
    {
        $this->access->assertAdministrator($actor);

        return DB::transaction(fn (): User => $this->provision($actor, $data, $context));
    }

    /** @param array{ip_address?: string|null, user_agent?: string|null} $context */
    public function createFromEmployee(User $actor, int $stuffId, string $password, array $context): User
    {
        $this->access->assertAdministrator($actor);

        return DB::transaction(function () use ($actor, $stuffId, $password, $context): User {
            $stuff = Stuff::query()->lockForUpdate()->findOrFail($stuffId);
            if ($stuff->user_id !== null || ! filled($stuff->email)) {
                throw ValidationException::withMessages(['stuff_id' => 'Select an employee with an email address and no existing account.']);
            }
            // Employee assignments do not silently become account access.
            $user = $this->provision($actor, ['name' => $stuff->full_name, 'email' => $stuff->email, 'password' => $password], $context);
            $stuff->user()->associate($user);
            $stuff->save();

            return $user;
        });
    }

    /** Replace a managed user's password without exposing it in access records or responses.
     * @param array{ip_address?: string|null, user_agent?: string|null} $context
     */
    public function resetPassword(User $actor, User $target, string $password, array $context): void
    {
        $this->access->assertAdministrator($actor);
        $this->access->assertTarget($target);

        DB::transaction(function () use ($actor, $target, $password, $context): void {
            $target = User::query()->lockForUpdate()->findOrFail($target->id);
            $this->access->assertTarget($target);
            $target->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            // Record only that a reset occurred; never persist the submitted password or hash.
            $this->access->audit($actor, $target, 'user_access.password_reset', 'Assigned a new account password.', null, [], $context);
        });
    }

    /** @param array{name: string, email: string, password: string} $data
     * @param  array{ip_address?: string|null, user_agent?: string|null}  $context
     */
    private function provision(User $actor, array $data, array $context): User
    {
        $email = Str::lower(trim($data['email']));
        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address already belongs to a user.']);
        }
        $user = User::query()->create([
            'name' => trim($data['name']), 'email' => $email,
            // The model's hashed cast stores the admin-supplied initial password.
            'password' => $data['password'], 'designation' => null,
            'is_active' => true, 'is_super_admin' => false,
            'branch_id' => null, 'branch_access_mode' => 'assigned',
        ]);
        $this->access->audit($actor, $user, 'user_access.created', 'Created an account without permissions or branch assignments.', null, $this->access->snapshot($user), $context);

        return $user;
    }

}
