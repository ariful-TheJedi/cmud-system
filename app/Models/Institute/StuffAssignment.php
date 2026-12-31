<?php

namespace App\Models\Institute;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ScopesToAssignedBranches;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StuffAssignment extends Model
{
    use ScopesToAssignedBranches;

    protected $fillable = [
        'stuff_id',
        'branch_id',
        'department_id',
    ];

    public function stuff(): BelongsTo
    {
        return $this->belongsTo(Stuff::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
