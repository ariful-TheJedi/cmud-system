<?php

namespace Database\Seeders\Setup;

use App\Models\Security\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use LogicException;

/** Create the first real administrator interactively without storing credentials in the repository. */
class InitialSuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->command === null) {
            throw new LogicException('Run this seeder from an interactive Artisan command.');
        }

        $name = trim((string) $this->command->ask('Super-admin name'));
        $email = strtolower(trim((string) $this->command->ask('Super-admin email')));

        if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Enter a name and a valid email address.');
        }

        $existingUser = User::query()->where('email', $email)->first();
        if ($existingUser !== null) {
            if ($existingUser->is_super_admin && $existingUser->is_active) {
                $this->command->info('An active super-admin with this email already exists; no account was changed.');

                return;
            }

            throw new LogicException('That email belongs to an existing non-admin or inactive account. No account was changed.');
        }

        $password = (string) $this->command->secret('Super-admin password (at least 12 characters)');
        $confirmation = (string) $this->command->secret('Confirm password');

        if (strlen($password) < 12 || ! hash_equals($password, $confirmation)) {
            throw new InvalidArgumentException('The password must be at least 12 characters and both entries must match.');
        }

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'email_verified_at' => now(),
            'is_active' => true,
            'is_super_admin' => true,
            'branch_access_mode' => 'all',
        ]);

        $this->command->info('The initial super-admin account was created.');
    }
}
