<?php

namespace App\Modules\Report\Analytics\Services;

use App\Models\Institute\Branch;
use App\Models\Academy\Enrollment;
use App\Models\Security\User;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use App\Support\Access\BranchAccess;
use Illuminate\Support\Carbon;

/** Builds course-level enrollment totals for each admission analytics time bucket. */
class AdmissionAnalyticsService
{
    public function __construct(private readonly InstituteProfile $instituteProfile) {}

    /** @return array<string, mixed> */
    public function forUser(User $user, string $period, ?int $branchId): array
    {
        if ($branchId !== null && ! BranchAccess::allows($user, $branchId)) {
            abort(403, 'You do not have access to this branch.');
        }
        if ($branchId !== null && ! Branch::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->where('is_active', true)
            ->whereKey($branchId)
            ->exists()) {
            abort(404, 'Branch not found.');
        }

        $now = Carbon::now();
        $start = match ($period) {
            'weekly' => $now->copy()->startOfWeek(),
            'monthly' => $now->copy()->startOfMonth(),
            'yearly' => $now->copy()->startOfYear(),
            default => null,
        };
        $accessibleBranchIds = BranchAccess::ids($user);

        $rows = Enrollment::query()
            ->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->where('courses.institute_id', $this->instituteProfile->id() ?? 0)
            ->when($accessibleBranchIds !== null, fn ($query) => $query->whereIn('enrollments.branch_id', $accessibleBranchIds))
            ->when($branchId !== null, fn ($query) => $query->where('enrollments.branch_id', $branchId))
            ->when($start !== null, fn ($query) => $query->whereBetween('enrollments.created_at', [$start, $now]))
            ->select('courses.id', 'courses.code', 'courses.name')
            ->selectRaw('DATE(enrollments.created_at) as admission_date')
            ->selectRaw('COUNT(enrollments.id) as admission_count')
            ->groupBy('courses.id', 'courses.code', 'courses.name', 'admission_date')
            ->orderBy('admission_date')
            ->get()
            ->all();

        $coursesById = [];
        $bucketTotals = [];
        foreach ($rows as $row) {
            $date = Carbon::parse($row->admission_date);
            [$bucketKey, $bucketLabel] = $this->bucketFor($period, $date);
            $courseId = (int) $row->id;
            $count = (int) $row->admission_count;
            $coursesById[$courseId] ??= [
                'id' => $courseId,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'admissions' => 0,
            ];
            $coursesById[$courseId]['admissions'] += $count;
            $bucketTotals[$bucketKey] ??= ['label' => $bucketLabel, 'total' => 0, 'courses' => []];
            $bucketTotals[$bucketKey]['total'] += $count;
            $bucketTotals[$bucketKey]['courses'][$courseId] = $count;
        }

        $buckets = $this->makeBuckets($period, $now, $rows);
        foreach ($buckets as &$bucket) {
            $populated = $bucketTotals[$bucket['key']] ?? null;
            $bucket['total_admissions'] = $populated['total'] ?? 0;
            $bucket['courses'] = [];
            foreach ($populated['courses'] ?? [] as $courseId => $count) {
                $bucket['courses'][] = ['id' => (int) $courseId, 'admissions' => (int) $count];
            }
        }
        unset($bucket);

        $courses = array_values($coursesById);
        usort($courses, fn (array $left, array $right): int => $right['admissions'] <=> $left['admissions'] ?: strcasecmp($left['name'], $right['name']));
        $branches = Branch::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->where('is_active', true)
            ->when($accessibleBranchIds !== null, fn ($query) => $query->whereIn('id', $accessibleBranchIds))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Branch $branch): array => ['id' => (int) $branch->id, 'name' => $branch->name])
            ->all();

        return [
            'period' => $period,
            'branch_id' => $branchId,
            'total_admissions' => array_sum(array_column($courses, 'admissions')),
            'courses' => $courses,
            'buckets' => $buckets,
            'branches' => $branches,
        ];
    }

    /** @return array{0: string, 1: string} */
    private function bucketFor(string $period, Carbon $date): array
    {
        return match ($period) {
            'weekly' => [$date->format('Y-m-d'), $date->format('D')],
            'monthly' => [$date->format('Y-m').'-'.(int) ceil($date->day / 7), 'Week '.(int) ceil($date->day / 7)],
            'yearly' => [$date->format('Y-m'), $date->format('M')],
            default => [$date->format('Y'), $date->format('Y')],
        };
    }

    /** @return array<int, array{key: string, label: string, total_admissions: int, courses: array<int, array{id: int, admissions: int}>}> */
    private function makeBuckets(string $period, Carbon $now, array $rows): array
    {
        $keys = match ($period) {
            'weekly' => collect(range(0, 6))->map(fn (int $offset) => $now->copy()->startOfWeek()->addDays($offset)->format('Y-m-d'))->all(),
            'monthly' => collect(range(1, (int) ceil($now->daysInMonth / 7)))->map(fn (int $week) => $now->format('Y-m').'-'.$week)->all(),
            'yearly' => collect(range(1, 12))->map(fn (int $month) => $now->format('Y').'-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT))->all(),
            default => $this->yearKeys($now, $rows),
        };

        return array_map(function (string $key) use ($period): array {
            $label = match ($period) {
                'weekly' => Carbon::parse($key)->format('D'),
                'monthly' => 'Week '.(int) substr($key, -1),
                'yearly' => Carbon::parse($key.'-01')->format('M'),
                default => $key,
            };

            return ['key' => $key, 'label' => $label, 'total_admissions' => 0, 'courses' => []];
        }, $keys);
    }

    /** @return list<string> */
    private function yearKeys(Carbon $now, array $rows): array
    {
        $firstYear = $rows === [] ? (int) $now->format('Y') : (int) Carbon::parse($rows[0]->admission_date)->format('Y');
        return collect(range($firstYear, (int) $now->format('Y')))->map(fn (int $year) => (string) $year)->all();
    }
}
