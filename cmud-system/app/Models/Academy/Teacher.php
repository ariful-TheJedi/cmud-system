<?php

namespace App\Models\Academy;

use App\Models\Finance\InstituteExpense;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Institute\Stuff;
use Illuminate\Database\Eloquent\Model;
use App\Models\Security\User;
use App\Support\Access\BranchAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Teacher extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('assigned_branches', function ($query): void {
            $user = Auth::user();
            $ids = $user instanceof User ? BranchAccess::ids($user) : null;
            if ($ids !== null) $query->whereHas('branches', fn ($branches) => $branches->whereIn('branches.id', $ids));
        });
    }

    protected $appends = ['photo_url'];

    protected $fillable = [
        'institute_id',
        'stuff_id',
        'teacher_code',
        'full_name',
        'phone',
        'email',
        'qualification',
        'specialization',
        'designation',
        'organization',
        'bmdc_number',
        'address',
        'photo_path',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** Resolve the stored teacher portrait through the configured public media disk. */
    public function getPhotoUrlAttribute(): ?string
    {
        return filled($this->photo_path)
            ? Storage::disk('public')->url($this->photo_path)
            : null;
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    /** @return BelongsTo<Stuff, $this> */
    public function stuff(): BelongsTo
    {
        return $this->belongsTo(Stuff::class);
    }

    /** Subjects are the direct teaching assignment targets for a teacher. */
    /** @return BelongsToMany<Subject, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'subject_teacher')
            ->withPivot(['teaching_role', 'is_active', 'notes'])
            ->withTimestamps();
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_teacher')->withTimestamps();
    }

    /** @return HasMany<InstituteExpense, $this> */
    public function instituteExpenses(): HasMany
    {
        return $this->hasMany(InstituteExpense::class);
    }
}
