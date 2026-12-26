<?php

namespace App\Models\Institute;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ScopesToAssignedBranches;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use ScopesToAssignedBranches;

    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'room_type',
        'floor',
        'capacity',
        'seat_count',
        'machines',
        'note',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'seat_count' => 'integer',
            'machines' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }
}
