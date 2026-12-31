<?php

namespace App\Models\Institute;

use Illuminate\Database\Eloquent\Model;
use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_branches', function ($query): void {
            $user = Auth::user();
            $ids = $user instanceof User ? BranchAccess::ids($user) : null;
            if ($ids === null) return;
            $query->whereHas('stock', fn ($stock) => $stock->whereIn('branch_id', $ids))
                ->where(fn ($scope) => $scope->whereNull('source_branch_id')->orWhereIn('source_branch_id', $ids))
                ->where(fn ($scope) => $scope->whereNull('destination_branch_id')->orWhereIn('destination_branch_id', $ids));
        });

        static::saving(function (StockMovement $movement): void {
            $user = Auth::user();
            if (! $user instanceof User) return;
            foreach ([$movement->source_branch_id, $movement->destination_branch_id] as $branchId) {
                if ($branchId !== null && ! BranchAccess::allows($user, (int) $branchId)) abort(403, 'This account is not assigned to the selected branch.');
            }
        });
    }

    protected $fillable = [
        'stock_id',
        'movement_type',
        'quantity',
        'stock_price_version_id',
        'source_branch_id',
        'destination_branch_id',
        'recorded_by',
        'transaction_key',
        'unit_cost',
        'reason',
        'movement_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'movement_date' => 'datetime',
        ];
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }

    public function stockPriceVersion(): BelongsTo
    {
        return $this->belongsTo(StockPriceVersion::class);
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
        return $this->belongsTo(\App\Models\Security\User::class, 'recorded_by');
    }
}
