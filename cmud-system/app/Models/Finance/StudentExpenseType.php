<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentExpenseType extends Model
{
    protected $fillable = ['code', 'name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<StudentExpensePriceVersion, $this> */
    public function priceVersions(): HasMany
    {
        return $this->hasMany(StudentExpensePriceVersion::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(StudentExpense::class);
    }
}
