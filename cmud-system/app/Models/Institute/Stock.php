<?php

namespace App\Models\Institute;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ScopesToAssignedBranches;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stock extends Model
{
    use ScopesToAssignedBranches;

    protected $fillable = [
        'branch_id',
        'stock_category_id',
        'item_code',
        'item_name',
        'unit',
        'quantity_on_hand',
        'reorder_level',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_on_hand' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function stockCategory(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function priceVersions(): HasMany
    {
        return $this->hasMany(StockPriceVersion::class);
    }
}
