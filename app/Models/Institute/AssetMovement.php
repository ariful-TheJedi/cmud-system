<?php

namespace App\Models\Institute;

use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** Immutable audit record for a registered, transferred, or retired asset. */
class AssetMovement extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_branches', function ($query): void {
            $user = Auth::user();
            $ids = $user instanceof User ? BranchAccess::ids($user) : null;
            if ($ids === null) return;
            $query->whereHas('asset', fn ($asset) => $asset->whereIn('branch_id', $ids))
                ->where(fn ($scope) => $scope->whereNull('source_branch_id')->orWhereIn('source_branch_id', $ids))
                ->where(fn ($scope) => $scope->whereNull('destination_branch_id')->orWhereIn('destination_branch_id', $ids));
        });

        static::saving(function (AssetMovement $movement): void {
            $user = Auth::user();
            if (! $user instanceof User) return;
            foreach ([$movement->source_branch_id, $movement->destination_branch_id] as $branchId) {
                if ($branchId !== null && ! BranchAccess::allows($user, (int) $branchId)) abort(403, 'This account is not assigned to the selected branch.');
            }
        });
    }

    protected $fillable = [
        'asset_id', 'movement_type', 'source_branch_id', 'destination_branch_id',
        'source_room_id', 'destination_room_id', 'recorded_by', 'reason',
        'movement_date', 'notes', 'transaction_key',
    ];

    protected function casts(): array
    {
        return ['movement_date' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function sourceBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'source_branch_id');
    }

    public function destinationBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'destination_branch_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
