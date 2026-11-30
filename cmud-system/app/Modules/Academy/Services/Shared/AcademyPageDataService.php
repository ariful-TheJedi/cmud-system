<?php

namespace App\Modules\Academy\Services\Shared;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\MedicalCollege;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Finance\PaymentMethod;
use Illuminate\Database\Eloquent\Collection;

class AcademyPageDataService
{
    /** Supply the course and branch catalog for academic availability settings. */
    public function academySettingsPageData(): array
    {
        return [
            'institutes' => Institute::query()->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->where('is_active', true)->with(['batches' => fn ($query) => $query->with('course:id,code,name')->orderBy('name')])->orderBy('name')->get(['id', 'institute_id', 'name']),
        ];
    }

    /** @return array{institutes: Collection<int, Institute>, branches: Collection<int, Branch>} */
    public function managementPageData(): array
    {
        return [
            'institutes' => Institute::query()->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'institute_id', 'name']),
        ];
    }

    /**
     * @return array{branches: Collection<int, Branch>, medicalColleges: Collection<int, MedicalCollege>}
     */
    public function admissionPageData(): array
    {
        return [
            'branches' => Branch::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'institute_id', 'name']),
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
            ->where('is_active', true)
            ->when(! auth()->user()?->is_super_admin, fn ($query) => $query->whereKey(auth()->user()?->branch_id))
            ->orderBy('name')
            ->get(['id', 'institute_id', 'name']);
        $batches = Batch::query()
            ->with(['course.priceVersions:id,course_id,branch_id,version_number,amount,effective_from,effective_to,status'])
            ->whereIn('branch_id', $branches->pluck('id'))
            ->whereIn('status', ['active', 'open', 'upcoming', 'ongoing'])
            ->orderBy('starts_on')
            ->get(['id', 'course_id', 'branch_id', 'name', 'admission_opens_on', 'admission_closes_on', 'starts_on', 'status']);
        $courses = Course::query()
            ->whereIn('id', $batches->pluck('course_id')->unique())
            ->where('is_active', true)
            ->where('is_available_for_enrollment', true)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'institute_id', 'name']);

        // Derive course availability from existing branch batches without a separate assignment table.
        $courses->each(function (Course $course) use ($batches, $branches): void {
            $branchIds = $batches->where('course_id', $course->id)->pluck('branch_id')->unique();
            $course->setAttribute('branches', $branches->whereIn('id', $branchIds)->values());
        });
        $instituteIds = $branches->pluck('institute_id')->unique();

        return [
            'branches' => $branches,
            'courses' => $courses,
            'batches' => $batches,
            'paymentMethods' => PaymentMethod::query()
                ->whereIn('institute_id', $instituteIds)
                ->where('is_active', true)
                ->where(function ($query): void {
                    $query->whereRaw('LOWER(name) IN (?, ?)', ['cash', 'mobile banking'])
                        ->orWhereRaw('LOWER(code) LIKE ?', ['%cash'])
                        ->orWhereRaw('LOWER(code) LIKE ?', ['%mobile_banking']);
                })
                ->orderBy('name')
                ->get(['id', 'institute_id', 'code', 'name', 'requires_transaction_reference', 'requires_sender_phone']),
        ];
    }
}
