<?php

namespace App\Modules\UserAccessControl\Services\UserAccessControl;

use App\Models\Institute\Branch;
use App\Models\Security\AuditLog;
use App\Models\Security\Permission;
use App\Models\Security\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Own direct user grants, branch assignments, optimistic concurrency, and their audit trail. */
class UserAccessService
{
    public function __construct(private readonly AccessCatalogService $catalog) {}

    public function assertAdministrator(User $actor): void
    {
        abort_unless($actor->is_active && $actor->is_super_admin, 403, 'Only an active super admin can manage user access.');
    }

    public function assertTarget(User $target): void
    {
        abort_if($target->is_super_admin, 403, 'Super-admin accounts cannot be changed through regular-user access management.');
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function directory(array $filters): array
    {
        $managedKeys = $this->catalog->managedKeys();
        $query = User::query()->with('branches:id,name,code,is_active')
            ->withCount(['permissions' => fn (Builder $query) => $query->where('guard_name', 'web')->whereIn('name', $managedKeys)]);
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            // Query bindings keep search input separate from SQL, including apostrophes.
            $query->where(function (Builder $query) use ($search): void {
                foreach (['name', 'email', 'designation'] as $column) {
                    $query->orWhereRaw('LOWER('.$column.') LIKE ?', ['%'.mb_strtolower($search).'%']);
                }
            });
        }
        if (($filters['filter'] ?? 'all') === 'inactive') {
            $query->where('is_active', false);
        } elseif (($filters['filter'] ?? 'all') === 'setup') {
            $query->where('is_active', true)->where('is_super_admin', false)->where(function (Builder $query) use ($managedKeys): void {
                $query->whereDoesntHave('permissions', fn (Builder $query) => $query->where('guard_name', 'web')->whereIn('name', $managedKeys))
                    ->orWhere(fn (Builder $query) => $query->where('branch_access_mode', 'assigned')->whereDoesntHave('branches', fn (Builder $query) => $query->where('is_active', true)));
            });
        }
        $paginator = $query->orderBy('name')->orderBy('id')->paginate($filters['per_page'] ?? 15);

        return [
            'data' => $paginator->getCollection()->map(fn (User $user): array => $this->summary($user))->all(),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
        ];
    }

    /** @return array<string, mixed> */
    public function summary(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'avatar' => $user->avatar, 'designation' => $user->designation,
            'is_active' => (bool) $user->is_active, 'is_super_admin' => (bool) $user->is_super_admin,
            'branch_access_mode' => $user->branch_access_mode,
            'branches' => $user->branches->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code, 'is_active' => $branch->is_active])->all(),
            'permissions_count' => (int) ($user->permissions_count ?? $user->permissions()->where('guard_name', 'web')->whereIn('name', $this->catalog->managedKeys())->count()),
            'can_manage_access' => ! $user->is_super_admin,
        ];
    }

    /** @return array<string, mixed> */
    public function snapshot(User $user): array
    {
        // Include database defaults and current state even immediately after account insertion.
        $user->refresh();
        $user->load(['branches', 'permissions']);

        return [
            'designation' => $user->designation, 'branch_access_mode' => $user->branch_access_mode,
            'branch_ids' => $user->branches->pluck('id')->sort()->values()->all(),
            // Include every guard and legacy grant in the version, without exposing secrets.
            'permissions' => $user->permissions->sortBy('id')->map(fn (Permission $permission): array => ['id' => $permission->id, 'key' => $permission->name, 'guard' => $permission->guard_name])->values()->all(),
            'is_active' => (bool) $user->is_active, 'is_super_admin' => (bool) $user->is_super_admin,
        ];
    }

    /** @return array<string, mixed> */
    public function details(User $user): array
    {
        $snapshot = $this->snapshot($user);
        $keys = $this->catalog->managedKeys();
        $managed = $user->permissions->filter(fn (Permission $permission): bool => $permission->guard_name === 'web' && in_array($permission->name, $keys, true));

        return [
            ...$this->summary($user),
            'branch_ids' => $snapshot['branch_ids'],
            'permission_keys' => $managed->pluck('name')->sort()->values()->all(),
            'unmanaged_permissions' => $user->permissions->diff($managed)->map(fn (Permission $permission): array => ['key' => $permission->name, 'guard' => $permission->guard_name])->values()->all(),
            'access_version' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
        ];
    }

    /** @param array<string, mixed> $data
     * @param  array{ip_address?: string|null, user_agent?: string|null}  $context
     * @return array<string, mixed>
     */
    public function update(User $actor, User $target, array $data, array $context): array
    {
        $this->assertAdministrator($actor);
        $this->assertTarget($target);

        return DB::transaction(function () use ($actor, $target, $data, $context): array {
            $target = User::query()->lockForUpdate()->findOrFail($target->id);
            $this->assertTarget($target);
            $before = $this->snapshot($target);
            $version = hash('sha256', json_encode($before, JSON_THROW_ON_ERROR));
            abort_unless(hash_equals($version, $data['access_version']), 409, 'This user’s access changed while you were editing. Reload their access before saving again.');
            $this->catalog->validateSelection($data['permission_keys']);

            $branchIds = $data['branch_access_mode'] === 'all' ? [] : array_map('intval', $data['branch_ids']);
            // Existing inactive assignments remain visible/removable, but cannot be newly granted.
            $addedBranches = array_diff($branchIds, $before['branch_ids']);
            if (Branch::query()->whereIn('id', $addedBranches)->where('is_active', false)->exists()) {
                throw ValidationException::withMessages(['branch_ids' => 'Only active branches can be newly assigned.']);
            }

            $managedKeys = $this->catalog->managedKeys();
            $unmanagedIds = $target->permissions->filter(fn (Permission $permission): bool => $permission->guard_name !== 'web' || ! in_array($permission->name, $managedKeys, true))->pluck('id')->all();
            $permissionIds = Permission::query()->where('guard_name', 'web')->whereIn('name', $data['permission_keys'])->pluck('id')->all();
            $target->forceFill(['designation' => filled($data['designation']) ? trim($data['designation']) : null, 'branch_access_mode' => $data['branch_access_mode']])->save();
            $target->permissions()->sync([...$unmanagedIds, ...$permissionIds]);
            $target->branches()->sync($branchIds);
            $after = $this->snapshot($target);

            if ($before !== $after) {
                $this->audit($actor, $target, 'user_access.updated', 'Updated designation, branch access, and permissions.', $before, $after, $context);
            }

            return $this->details($target);
        });
    }

    /** @param array<string, mixed>|null $before
     * @param  array<string, mixed>  $after
     * @param  array{ip_address?: string|null, user_agent?: string|null}  $context
     */
    public function audit(User $actor, User $target, string $action, string $description, ?array $before, array $after, array $context): void
    {
        AuditLog::query()->create([
            'actor_user_id' => $actor->id, 'subject_type' => $target->getMorphClass(), 'subject_id' => $target->id,
            'action' => $action, 'description' => $description, 'old_values' => $before, 'new_values' => $after,
            'ip_address' => $context['ip_address'] ?? null, 'user_agent' => $context['user_agent'] ?? null,
        ]);
    }

    /** @return array<string, mixed> */
    public function history(User $target, int $perPage = 15): array
    {
        $paginator = AuditLog::query()->where('subject_type', $target->getMorphClass())->where('subject_id', $target->id)
            ->whereIn('action', ['user_access.created', 'user_access.updated', 'user_access.password_reset'])->with('actor:id,name')
            ->orderByDesc('id')->paginate($perPage);

        return [
            'data' => $paginator->getCollection()->map(fn (AuditLog $log): array => [
                'id' => $log->id, 'action' => $log->action, 'description' => $log->description,
                'actor' => $log->actor ? ['id' => $log->actor->id, 'name' => $log->actor->name] : null,
                'old_values' => $log->old_values, 'new_values' => $log->new_values, 'created_at' => $log->created_at->toISOString(),
            ])->all(),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ];
    }
}
