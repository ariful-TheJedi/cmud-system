<?php

namespace Database\Seeders\Development;

use App\Models\Institute\Branch;
use App\Models\Security\Permission;
use App\Models\Security\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;

/** Seed dedicated local accounts for exercising user access APIs and screens. */
class UserAccessControlTestSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('User access test accounts may only be seeded in local or testing environments.');
        }

        $branches = Branch::query()->where('is_active', true)->orderBy('id')->get();
        if ($branches->isEmpty()) {
            throw new LogicException('Seed at least one active branch before seeding user access test accounts.');
        }

        $registeredKeys = Permission::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->all();

        DB::transaction(function () use ($branches, $registeredKeys): void {
            $this->seedAccount(
                email: 'access.academy@example.invalid',
                name: 'Access Test - Academy',
                designation: 'Academic coordinator',
                active: true,
                branchIds: [$branches[0]->id, ...($branches->count() > 1 ? [$branches[1]->id] : [])],
                permissionKeys: $this->pageKeys('academy', 'students', $registeredKeys),
            );

            $this->seedAccount(
                email: 'access.finance@example.invalid',
                name: 'Access Test - Finance',
                designation: 'Accounts officer',
                active: true,
                branchIds: [$branches[$branches->count() > 1 ? 1 : 0]->id],
                permissionKeys: $this->pageKeys('finance', 'student-payments', $registeredKeys),
            );

            // This user exercises the active "Needs setup" state in the directory.
            $this->seedAccount(
                email: 'access.setup@example.invalid',
                name: 'Access Test - Needs Setup',
                designation: 'Branch assistant',
                active: true,
                branchIds: [],
                permissionKeys: [],
            );

            // This user exercises the inactive filter and status badge.
            $this->seedAccount(
                email: 'access.inactive@example.invalid',
                name: 'Access Test - Inactive',
                designation: 'Former branch assistant',
                active: false,
                branchIds: [$branches[0]->id],
                permissionKeys: $this->pageKeys('academy', 'students', $registeredKeys),
            );
        });
    }

    /** @param array<int, string> $registeredKeys
     * @return array<int, string>
     */
    private function pageKeys(string $module, string $pageId, array $registeredKeys): array
    {
        $page = collect(config("user-access.{$module}.pages", []))
            ->firstWhere('id', $pageId);

        if ($page === null) {
            throw new LogicException("The {$module}.{$pageId} access page is not configured.");
        }

        $keys = collect($page['access_keys'])
            ->merge(collect($page['categories'])->pluck('keys')->flatten())
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            throw new LogicException("The {$module}.{$pageId} access page has no configured permissions.");
        }

        $missingKeys = $keys->diff($registeredKeys)->all();
        if ($missingKeys !== []) {
            throw new LogicException('Run the permission catalog migration before seeding access test accounts.');
        }

        return $keys->all();
    }

    /** @param array<int, int> $branchIds
     * @param array<int, string> $permissionKeys
     */
    private function seedAccount(
        string $email,
        string $name,
        string $designation,
        bool $active,
        array $branchIds,
        array $permissionKeys,
    ): void {
        $user = User::query()->firstOrNew(['email' => $email]);
        if (! $user->exists) {
            $user->password = Hash::make(Str::random(48));
        }

        $user->forceFill([
            'name' => $name,
            'designation' => $designation,
            'is_active' => $active,
            'is_super_admin' => false,
            'branch_access_mode' => 'assigned',
        ])->save();

        $permissionIds = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', $permissionKeys)
            ->pluck('id')
            ->all();

        $user->branches()->sync($branchIds);
        $user->permissions()->sync($permissionIds);
    }
}
