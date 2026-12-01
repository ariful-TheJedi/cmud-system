<?php

namespace App\Modules\Institute\Services\Institute;

use App\Models\Institute\Institute;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** Provides the configured institute profile to modules that need its identity. */
class InstituteProfile
{
    /** Return the system's single institute, if it has been configured. */
    public function current(): ?Institute
    {
        return Institute::query()->orderBy('id')->first();
    }

    /** Return the configured institute ID, if setup has created the profile. */
    public function id(): ?int
    {
        $id = $this->current()?->getKey();

        return $id === null ? null : (int) $id;
    }

    /** Return the configured institute or produce the standard not-found response. */
    public function requireCurrent(): Institute
    {
        return $this->current() ?? throw (new ModelNotFoundException())->setModel(Institute::class);
    }
}
