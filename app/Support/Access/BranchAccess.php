<?php

namespace App\Support\Access;

use App\Models\Security\User;
use Illuminate\Support\Facades\DB;

/** Resolve the authenticated user's effective branch scope from access-control assignments. */
final class BranchAccess
{
    /** @return list<int>|null Null means explicitly configured for all branches. */
    public static function ids(?User $user): ?array
    {
        if ($user === null || $user->is_super_admin || $user->branch_access_mode === 'all') {
            return null;
        }

        return DB::table('user_branches')
            ->join('branches', 'branches.id', '=', 'user_branches.branch_id')
            ->where('user_branches.user_id', $user->getKey())
            ->where('branches.is_active', true)
            ->pluck('user_branches.branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public static function allows(?User $user, ?int $branchId): bool
    {
        if ($user === null) return false;
        $ids = self::ids($user);
        if ($ids === null) return true;

        return $branchId !== null && in_array($branchId, $ids, true);
    }
}
