<?php

namespace App\Models\Concerns;

use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Apply branch assignments to reads and reject writes targeting an unassigned branch. */
trait ScopesToAssignedBranches
{
    protected static function bootScopesToAssignedBranches(): void
    {
        static::addGlobalScope('assigned_branches', function (Builder $query): void {
            $user = Auth::user();
            if (! $user instanceof User) return;
            $ids = BranchAccess::ids($user);
            if ($ids === null) return;

            $column = method_exists($query->getModel(), 'branchScopeColumn')
                ? $query->getModel()->branchScopeColumn()
                : 'branch_id';

            if ($column === 'id') $column = $query->getModel()->qualifyColumn($query->getModel()->getKeyName());
            else $column = $query->getModel()->qualifyColumn($column);

            $query->where(function (Builder $branchQuery) use ($query, $column, $ids): void {
                $branchQuery->whereIn($column, $ids);
                if (method_exists($query->getModel(), 'branchScopeIncludesShared') && $query->getModel()->branchScopeIncludesShared()) {
                    $branchQuery->orWhereNull($column);
                }
            });
        });

        static::saving(function (Model $model): void {
            $user = Auth::user();
            if (! $user instanceof User) return;
            if (method_exists($model, 'branchScopeColumn') && $model->branchScopeColumn() === 'id') return;
            if ($model->getAttribute('branch_id') === null) {
                $ids = BranchAccess::ids($user);
                $allowsShared = method_exists($model, 'branchScopeIncludesShared') && $model->branchScopeIncludesShared();
                if ($ids !== null || ($allowsShared && ! $user->is_super_admin)) {
                    abort(403, 'This account must use an assigned branch for this record.');
                }
                return;
            }
            if (! BranchAccess::allows($user, (int) $model->getAttribute('branch_id'))) {
                abort(403, 'This account is not assigned to the selected branch.');
            }
        });
    }

    protected function branchScopeColumn(): string
    {
        return 'branch_id';
    }

    protected function branchScopeIncludesShared(): bool
    {
        return false;
    }
}
