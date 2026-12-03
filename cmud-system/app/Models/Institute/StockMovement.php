<?php

namespace App\Models\Institute;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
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
