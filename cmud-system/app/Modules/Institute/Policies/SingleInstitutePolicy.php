<?php

namespace App\Modules\Institute\Policies;

use App\Models\Institute\Institute;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/** Defines the single-institute boundary for this deployment. */
class SingleInstitutePolicy
{
    public function __construct(private readonly InstituteProfile $profile)
    {
    }

    /** Return the canonical institute, selected by stable primary-key order. */
    public function current(): ?Institute
    {
        return $this->profile->current();
    }

    /** Return the canonical institute ID for request validation. */
    public function currentId(): ?int
    {
        return $this->profile->id();
    }

    /** Ensure a route-bound institute is the one configured for this system. */
    public function assertCurrent(Institute $institute): void
    {
        if ($this->currentId() !== (int) $institute->getKey()) {
            throw (new ModelNotFoundException())->setModel(Institute::class, [$institute->getKey()]);
        }
    }

    /** Reject creation after the system's institute has been provisioned. */
    public function assertCanCreate(): void
    {
        if (Institute::query()->exists()) {
            throw ValidationException::withMessages([
                'institute' => 'This system supports one institute. Update the configured institute instead of creating another.',
            ]);
        }
    }
}
