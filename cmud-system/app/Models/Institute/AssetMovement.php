<?php

namespace App\Models\Institute;

use App\Models\Security\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Immutable audit record for a registered, transferred, or retired asset. */
class AssetMovement extends Model
{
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
