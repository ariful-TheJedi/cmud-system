<?php

namespace App\Modules\Finance\Services;

use App\Models\Academy\Course;
use App\Models\Academy\CoursePriceVersion;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Maintains approved default course fees while preserving each historical version. */
class CourseFeeControlService
{
    /** Return compact search results, not the course's complete fee history. */
    public function searchCourses(?string $search, int $perPage = 20): LengthAwarePaginator
    {
        $today = CarbonImmutable::today();
        $courses = DB::table('courses')
            ->where('certificate_only', false)
            ->when(filled($search), function ($query) use ($search): void {
                $term = '%'.mb_strtolower(trim((string) $search)).'%';
                $query->where(fn ($courses) => $courses
                    ->whereRaw('LOWER(courses.name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(courses.code) LIKE ?', [$term]));
            });

        // Count without the display joins; the result query fetches one current fee per course.
        $total = (clone $courses)->count();
        $currentFeeId = DB::table('course_price_versions')->select('id')
            ->whereColumn('course_id', 'courses.id')->whereNull('branch_id')->where('status', 'approved')
            ->where('effective_from', '<=', $today->endOfDay()->toDateTimeString())
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>=', $today->toDateString()))
            ->orderByDesc('effective_from')->orderByDesc('version_number')->limit(1);

        return $courses->leftJoin('institutes', 'institutes.id', '=', 'courses.institute_id')
            ->leftJoin('course_price_versions as fee', fn (JoinClause $join) => $join->where('fee.id', '=', $currentFeeId))
            ->select(['courses.id', 'courses.code', 'courses.name', 'courses.institute_id', 'institutes.name as institute_name',
                'fee.id as fee_id', 'fee.version_number', 'fee.amount', 'fee.effective_from', 'fee.effective_to'])
            ->orderBy('courses.name')->orderBy('courses.id')
            ->paginate(min(max($perPage, 1), 100), total: $total)
            ->through(fn ($row): array => [
                'id' => (int) $row->id, 'code' => $row->code, 'name' => $row->name,
                'institute' => $row->institute_name === null ? null : ['id' => (int) $row->institute_id, 'name' => $row->institute_name],
                'price_versions' => $row->fee_id === null ? [] : [[
                    'id' => (int) $row->fee_id, 'version_number' => (int) $row->version_number,
                    'amount' => number_format((float) $row->amount, 2, '.', ''), 'branch_id' => null, 'status' => 'approved',
                    'effective_from' => substr($row->effective_from, 0, 10),
                    'effective_to' => $row->effective_to === null ? null : substr($row->effective_to, 0, 10),
                ]],
            ]);
    }

    public function updateDefaultFee(Course $course, string $amount, int $approvedBy, ?string $effectiveFrom = null): CoursePriceVersion
    {
        if ($course->certificate_only) {
            throw ValidationException::withMessages([
                'amount' => 'Certificate-only courses cannot have a tuition price.',
            ]);
        }

        $effectiveDate = $effectiveFrom === null
            ? CarbonImmutable::today()
            : CarbonImmutable::parse($effectiveFrom)->startOfDay();

        return DB::transaction(function () use ($course, $amount, $approvedBy, $effectiveDate): CoursePriceVersion {
            Course::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();
            $approvedVersions = $course->priceVersions()
                ->whereNull('branch_id')
                ->where('status', 'approved')
                ->orderBy('effective_from')
                ->orderBy('version_number')
                ->lockForUpdate()
                ->get();

            $sameDateVersion = $approvedVersions->first(
                fn (CoursePriceVersion $version): bool => $version->effective_from->isSameDay($effectiveDate),
            );
            if ($sameDateVersion !== null) {
                if (bccomp((string) $sameDateVersion->amount, $amount, 2) === 0) {
                    return $sameDateVersion;
                }
                if ($sameDateVersion->enrollments()->exists()) {
                    throw ValidationException::withMessages([
                        'amount' => 'This fee version is already used by an enrollment and cannot be changed.',
                    ]);
                }

                $sameDateVersion->update(['amount' => $amount, 'approved_by' => $approvedBy, 'approved_at' => now()]);

                return $sameDateVersion->refresh();
            }

            $previousVersion = $approvedVersions
                ->filter(fn (CoursePriceVersion $version): bool => $version->effective_from->lessThan($effectiveDate))
                ->sortByDesc('effective_from')
                ->first();
            if ($previousVersion !== null
                && ($previousVersion->effective_to === null || $previousVersion->effective_to->greaterThanOrEqualTo($effectiveDate))) {
                $previousVersion->update(['effective_to' => $effectiveDate->subDay()]);
            }

            $nextVersion = $approvedVersions
                ->filter(fn (CoursePriceVersion $version): bool => $version->effective_from->greaterThan($effectiveDate))
                ->sortBy('effective_from')
                ->first();
            $effectiveTo = $nextVersion?->effective_from->subDay();

            $versionNumber = (int) $course->priceVersions()->whereNull('branch_id')->max('version_number') + 1;

            return $course->priceVersions()->create([
                'branch_id' => null,
                'version_number' => $versionNumber,
                'amount' => $amount,
                'effective_from' => $effectiveDate,
                'effective_to' => $effectiveTo,
                'status' => 'approved',
                'approved_by' => $approvedBy,
                'approved_at' => now(),
                'notes' => 'Set through Academic Fee Control.',
            ]);
        });
    }
}
