<?php

namespace App\Models\Academy;

use App\Models\Institute\Institute;
use App\Models\Security\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A saved weekly class schedule and its theory/practical session details. */
class ClassRoutine extends Model
{
    protected $fillable = [
        'institute_id',
        'created_by',
        'name',
        'routine_type',
        'status',
        'start_date',
        'entries',
        'published_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'entries' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
