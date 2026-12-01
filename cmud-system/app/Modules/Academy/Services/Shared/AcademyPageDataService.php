<?php

namespace App\Modules\Academy\Services\Shared;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\MedicalCollege;
use App\Models\Institute\Branch;
use App\Models\Finance\PaymentMethod;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

class AcademyPageDataService
{
    public function __construct(private readonly InstituteProfile $instituteProfile)
    {
    }

    /** Supply the course and branch catalog for academic availability settings. */
    public function academySettingsPageData(): array
    {
        $institute = $this->instituteProfile->current();

        return [
            'institutes' => $institute ? collect([$institute->only(['id', 'name'])]) : collect(),
            'branches' => Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->where('is_active', true)->with(['batches' => fn ($query) => $query->with('course:id,code,name')->orderBy('name')])->orderBy('name')->get(['id', 'institute_id', 'name']),
        ];
    }

    /** Return the configured institute's branches for Academy management pages. */
    public function managementPageData(): array
    {
        return [
            'branches' => Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->orderBy('name')->get(['id', 'institute_id', 'name']),
        ];
    }

    /**
     * @return array{branches: Collection<int, Branch>, medicalColleges: Collection<int, MedicalCollege>}
     */
    public function admissionPageData(): array
    {
        return [
            'branches' => Branch::query()
                ->where('institute_id', $this->instituteProfile->id() ?? 0)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'medicalColleges' => MedicalCollege::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    /** Supply the finance choices needed to record a payment for a new enrollment. */
    public function enrollmentPageData(): array
    {
        $branches = Branch::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->where('is_active', true)
            ->when(! auth()->user()?->is_super_admin, fn ($query) => $query->whereKey(auth()->user()?->branch_id))
            ->orderBy('name')
            ->get(['id', 'name']);
        $batches = Batch::query()
            ->with(['course.priceVersions:id,course_id,branch_id,version_number,amount,effective_from,effective_to,status'])
            ->whereIn('branch_id', $branches->pluck('id'))
            ->whereIn('status', ['active', 'open', 'upcoming', 'ongoing'])
            ->orderBy('starts_on')
            ->get(['id', 'course_id', 'branch_id', 'name', 'admission_opens_on', 'admission_closes_on', 'starts_on', 'status']);
        $courseQuery = Course::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->where('is_active', true)
            ->where('is_available_for_enrollment', true)
            ->where('status', 'active')
            ->orderBy('name');
        if (Schema::hasTable('course_branch')) {
            $courseQuery->whereHas('branches', fn ($query) => $query->whereIn('branches.id', $branches->pluck('id')))
                ->with(['branches' => fn ($query) => $query->whereIn('branches.id', $branches->pluck('id'))]);
        } else {
            $courseQuery->whereIn('id', $batches->pluck('course_id')->unique());
        }
        $courses = $courseQuery
            ->with('priceVersions:id,course_id,branch_id,version_number,amount,effective_from,effective_to,status')
            ->get(['id', 'name']);
        if (! Schema::hasTable('course_branch')) {
            $courses->each(function (Course $course) use ($batches, $branches): void {
                $branchIds = $batches->where('course_id', $course->id)->pluck('branch_id')->unique();
                $course->setAttribute('branches', $branches->whereIn('id', $branchIds)->values());
            });
        }
        $instituteId = $this->instituteProfile->id();

        return [
            'branches' => $branches,
            'courses' => $courses,
            'batches' => $batches,
            'paymentMethods' => PaymentMethod::query()
                ->where('institute_id', $instituteId ?? 0)
                ->where('is_active', true)
                ->where(function ($query): void {
                    $query->whereRaw('LOWER(name) IN (?, ?)', ['cash', 'mobile banking'])
                        ->orWhereRaw('LOWER(code) LIKE ?', ['%cash'])
                        ->orWhereRaw('LOWER(code) LIKE ?', ['%mobile_banking']);
                })
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'requires_transaction_reference', 'requires_sender_phone']),
        ];
    }
}
