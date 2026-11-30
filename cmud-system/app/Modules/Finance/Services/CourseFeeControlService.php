<?php

namespace App\Modules\Finance\Services;

use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Maintains approved default course fees while preserving each historical version. */
class CourseFeeControlService
{
    /** @return LengthAwarePaginator<int, Course> */
    public function searchCourses(?string $search, int $perPage = 20): LengthAwarePaginator
    {
        return Course::query()
            ->when(filled($search), function ($query) use ($search): void {
                $term = '%'.mb_strtolower(trim((string) $search)).'%';
                $query->where(fn ($courses) => $courses
                    ->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$term]));
            })
            ->with('institute:id,name')
            ->with(['priceVersions' => fn ($prices) => $prices
                ->whereNull('branch_id')
                ->where('status', 'approved')
                ->orderByDesc('effective_from')
                ->orderByDesc('version_number')])
            ->orderBy('name')
            ->paginate(min(max($perPage, 1), 100));
    }

    public function updateDefaultFee(Course $course, string $amount, int $approvedBy): CoursePriceVersion
    {
        return DB::transaction(function () use ($course, $amount, $approvedBy): CoursePriceVersion {
            Course::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();
            $today = CarbonImmutable::today();
            $activeVersion = $course->priceVersions()
                ->whereNull('branch_id')
                ->where('status', 'approved')
                ->whereDate('effective_from', '<=', $today)
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
                ->orderByDesc('effective_from')
                ->lockForUpdate()
                ->first();

            if ($activeVersion && bccomp((string) $activeVersion->amount, $amount, 2) === 0) {
                return $activeVersion;
            }

            if ($activeVersion && $activeVersion->effective_from->isSameDay($today)) {
                // Keep the same-day version stable when already referenced by an enrollment.
                if ($activeVersion->enrollments()->exists()) {
                    throw ValidationException::withMessages([
                        'amount' => 'This fee version is already used by an enrollment. Try again tomorrow to preserve its history.',
                    ]);
                }

                $activeVersion->update(['amount' => $amount, 'approved_by' => $approvedBy, 'approved_at' => now()]);

                return $activeVersion->refresh();
            }

            if ($activeVersion) {
                $activeVersion->update(['effective_to' => $today->subDay()]);
            }

            $versionNumber = (int) $course->priceVersions()->whereNull('branch_id')->max('version_number') + 1;

            return $course->priceVersions()->create([
                'branch_id' => null,
                'version_number' => $versionNumber,
                'amount' => $amount,
                'effective_from' => $today,
                'effective_to' => null,
                'status' => 'approved',
                'approved_by' => $approvedBy,
                'approved_at' => now(),
                'notes' => 'Set through Academic Fee Control.',
            ]);
        });
    }
}
