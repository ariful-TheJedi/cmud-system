<?php

namespace App\Models\Concerns;

use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Scope child records through their enrollment's assigned branch. */
trait ScopesViaAssignedEnrollment
{
    protected static function bootScopesViaAssignedEnrollment(): void
    {
        static::addGlobalScope('assigned_branches', function (Builder $query): void {
            $user = Auth::user();
            $ids = $user instanceof User ? BranchAccess::ids($user) : null;
            if ($ids !== null) $query->whereHas('enrollment', fn (Builder $enrollments) => $enrollments->whereIn('branch_id', $ids));
        });

        static::saving(function (Model $model): void {
            $user = Auth::user();
            if (! $user instanceof User || ! $model->getAttribute('enrollment_id')) return;
            $branchId = $model->enrollment()->value('branch_id');
            if ($branchId === null || ! BranchAccess::allows($user, (int) $branchId)) abort(403, 'This account is not assigned to the selected branch.');
        });
    }
}
