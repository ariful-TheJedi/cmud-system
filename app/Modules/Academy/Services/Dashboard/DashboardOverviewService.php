<?php

namespace App\Modules\Academy\Services\Dashboard;

use App\Enums\Academy\EnrollmentStatus;
use App\Models\Academy\Course;
use App\Models\Academy\Enrollment;
use App\Models\Academy\Teacher;
use App\Models\Institute\Stuff;
use App\Models\Institute\Branch;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Support\Carbon;

/** Builds institute and assigned-branch scoped counts for the dashboard header. */
class DashboardOverviewService
{
    public function __construct(private readonly InstituteProfile $instituteProfile)
    {
    }

    /** @return array{ongoing_enrollments: int, teachers: int, institute_staff: int, active_courses: int, new_today: int, can_view_admission_analytics: bool, can_view_revenue_analytics: bool, branches: array<int, array{id: int, name: string}>} */
    public function summary(bool $canViewAdmission, bool $canViewRevenue): array
    {
        $instituteId = $this->instituteProfile->id() ?? 0;
        $activeStatuses = [EnrollmentStatus::Enrolled->value, EnrollmentStatus::Ongoing->value];

        return [
            'ongoing_enrollments' => Enrollment::query()
                ->whereHas('course', fn ($query) => $query->where('institute_id', $instituteId))
                ->whereIn('status', $activeStatuses)
                ->count(),
            'teachers' => Teacher::query()->where('institute_id', $instituteId)->where('is_active', true)->count(),
            'institute_staff' => Stuff::query()->where('institute_id', $instituteId)->where('employment_status', 'active')->count(),
            'active_courses' => Course::query()->where('institute_id', $instituteId)->where('status', 'active')->count(),
            'new_today' => Enrollment::query()
                ->whereHas('course', fn ($query) => $query->where('institute_id', $instituteId))
                ->whereDate('created_at', Carbon::today())
                ->count(),
            'can_view_admission_analytics' => $canViewAdmission,
            'can_view_revenue_analytics' => $canViewRevenue,
            'branches' => Branch::query()->where('institute_id', $instituteId)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name'])->map(fn (Branch $branch): array => [
                    'id' => (int) $branch->id,
                    'name' => $branch->name,
                ])->all(),
        ];
    }
}
