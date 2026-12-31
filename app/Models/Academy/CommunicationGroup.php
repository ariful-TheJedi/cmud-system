<?php

namespace App\Models\Academy;

use App\Models\Institute\Institute;
use App\Models\Institute\Branch;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\ScopesToAssignedBranches;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunicationGroup extends Model
{
    use ScopesToAssignedBranches;

    protected $fillable = [
        'institute_id',
        'branch_id',
        'course_id',
        'batch_id',
        'name',
        'platform',
        'group_url',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return HasMany<StudentGroupMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(StudentGroupMembership::class);
    }
}
