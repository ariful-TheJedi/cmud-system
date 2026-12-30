<?php

namespace App\Modules\Academy\Services\Catalog;

use App\Models\Academy\Batch;
use App\Models\Academy\Course;
use App\Models\Academy\CourseStage;
use App\Models\Academy\Subject;
use App\Models\Institute\Branch;
use App\Modules\Academy\Certificate\Policies\CertificateCourseReadinessPolicy;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Owns persistence and relationship synchronization for the Academy catalog.
 * Request parsing and HTTP response formatting stay in the controller.
 */
class AcademyCatalogService
{
    public function __construct(private readonly InstituteProfile $instituteProfile) {}

    /** Return courses with their reusable direct modules and stage assignments. */
    /** @return LengthAwarePaginator<int, Course> */
    public function courses(int $perPage = 15): LengthAwarePaginator
    {
        $courses = Course::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->with([
                'subjects:id,code,name',
                'stages.subjects:id,code,name',
                'batches:id,course_id,branch_id,code,name,status',
                'batches.branch:id,name,is_active',
                'priceVersions:id,course_id,branch_id,version_number,amount,effective_from,effective_to,status',
            ])
            ->when(Schema::hasTable('course_branch'), fn ($query) => $query->with('branches:id,institute_id,name,is_active'))
            ->orderBy('name')
            ->paginate($perPage);

        // The catalog's subjects field represents all modules used by the course, including stage links.
        $courses->getCollection()->each(function (Course $course): void {
            $stageSubjects = $course->stages->flatMap(fn (CourseStage $stage) => $stage->subjects);
            $course->setRelation('subjects', $course->subjects->merge($stageSubjects)->unique('id')->values());
            if (! Schema::hasTable('course_branch')) {
                $course->setAttribute('branches', $course->batches->pluck('branch')->filter()->unique('id')->values());
            }
        });

        return $courses;
    }

    public function courseDetails(Course $course): Course
    {
        $relations = [
            'subjects:id,code,name',
            'stages:id,course_id,code,name,sequence_number,duration_months,is_mandatory,requires_exam,certificate_enabled,is_active',
            'stages.subjects:id,code,name',
            'batches' => fn ($query) => $query
                ->select('id', 'course_id', 'branch_id', 'code', 'name', 'status', 'starts_on', 'capacity')
                ->withCount(['currentlyEnrolledStudents as enrolled_students_count']),
            'batches.branch:id,name,is_active',
            'priceVersions:id,course_id,branch_id,version_number,amount,effective_from,effective_to,status',
        ];
        if (Schema::hasTable('course_branch')) {
            $relations[] = 'branches:id,institute_id,name,is_active';
        }
        $course->load($relations);
        if (! Schema::hasTable('course_branch')) {
            $course->setAttribute('branches', $course->batches->pluck('branch')->filter()->unique('id')->values());
        }

        return $course;
    }

    /** Return a paginated batch list with its course and branch labels. */
    /** @return LengthAwarePaginator<int, Batch> */
    public function batches(int $perPage = 15, ?string $search = null): LengthAwarePaginator
    {
        return Batch::query()
            ->whereHas('course', fn ($query) => $query->where('institute_id', $this->instituteProfile->id() ?? 0))
            // Search before pagination so matches on other pages remain discoverable.
            ->when(trim($search ?? '') !== '', function ($query) use ($search): void {
                $term = '%'.mb_strtolower(trim($search)).'%';
                $query->where(function ($query) use ($term): void {
                    $query->whereRaw('LOWER(name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$term])
                        ->orWhereHas('course', fn ($course) => $course->where(fn ($course) => $course
                            ->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(code) LIKE ?', [$term])))
                        ->orWhereHas('branch', fn ($branch) => $branch->where(fn ($branch) => $branch
                            ->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(code) LIKE ?', [$term])));
                });
            })
            ->with(['course:id,code,name', 'branch:id,name'])
            ->withCount(['currentlyEnrolledStudents as enrolled_students_count'])
            ->orderByDesc('starts_on')
            ->paginate($perPage);
    }

    public function batchDetails(Batch $batch): Batch
    {
        return $batch->load(['course:id,code,name', 'branch:id,name'])
            ->loadCount(['currentlyEnrolledStudents as enrolled_students_count']);
    }

    /** @return LengthAwarePaginator<int, CourseStage> */
    public function stages(Course $course): LengthAwarePaginator
    {
        return $course->stages()
            ->with('subjects:id,code,name')
            ->orderBy('sequence_number')
            ->paginate(100);
    }

    public function stageDetails(Course $course, CourseStage $stage): CourseStage
    {
        $this->assertStageBelongsToCourse($course, $stage);

        return $stage->load(['course:id,code,name', 'subjects:id,code,name']);
    }

    /** Return independent modules with their course and stage assignments. */
    /** @return LengthAwarePaginator<int, Subject> */
    public function subjects(int $perPage = 15, ?string $search = null): LengthAwarePaginator
    {
        return Subject::query()
            ->when(filled($search), function ($query) use ($search): void {
                $term = '%'.mb_strtolower(trim((string) $search)).'%';

                // Search module details and linked course/stage names across every page.
                $query->where(function ($searchQuery) use ($term): void {
                    $searchQuery
                        ->whereRaw('LOWER(name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(code) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(description) LIKE ?', [$term])
                        ->orWhereHas('courses', fn ($courseQuery) => $courseQuery
                            ->whereRaw('LOWER(courses.name) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(courses.code) LIKE ?', [$term]))
                        ->orWhereHas('courseStages', fn ($stageQuery) => $stageQuery
                            ->whereRaw('LOWER(course_stages.name) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(course_stages.code) LIKE ?', [$term])
                            ->orWhereHas('course', fn ($courseQuery) => $courseQuery
                                ->whereRaw('LOWER(courses.name) LIKE ?', [$term])
                                ->orWhereRaw('LOWER(courses.code) LIKE ?', [$term])));
                });
            })
            ->with(['courses:id,code,name', 'courseStages:id,course_id,code,name,sequence_number', 'courseStages.course:id,code,name'])
            ->orderBy('name')
            ->paginate($perPage);
    }

    /** @param array<string, mixed> $data */
    public function createCourse(array $data): Course
    {
        return DB::transaction(function () use ($data): Course {
            // Keep reusable module links in the course pivot, never on subject rows.
            $subjectIds = $data['subject_ids'] ?? null;
            $branchIds = $data['branch_ids'] ?? null;
            $structureType = $data['structure_type'] ?? 'semesters';
            $certificateOnly = (bool) ($data['certificate_only'] ?? false);
            $singleRequiresExam = (bool) ($data['single_requires_exam'] ?? false);
            unset($data['subject_ids'], $data['branch_ids'], $data['structure_type'], $data['single_requires_exam']);

            $status = $data['status'] ?? (($data['is_active'] ?? true) ? 'active' : 'inactive');
            $data['status'] = $status;
            $data['is_active'] = $status === 'active';
            $data['is_available_for_enrollment'] = (bool) ($data['is_available_for_enrollment'] ?? $status === 'active');

            if ($certificateOnly) {
                if (! is_array($branchIds) || $branchIds === []) {
                    throw ValidationException::withMessages(['branch_ids' => 'Assign a certificate-only course to at least one branch.']);
                }
                if (is_array($subjectIds) && $subjectIds !== []) {
                    throw ValidationException::withMessages(['subject_ids' => 'Certificate-only courses cannot have modules.']);
                }
                $data['duration_months'] = 0;
                $data['completion_period_months'] = 0;
                $data['certificate_only'] = true;
            }

            app(CertificateCourseReadinessPolicy::class)->assertNewCourseSetup($status, $data['is_available_for_enrollment']);

            $data['institute_id'] = $this->instituteProfile->requireCurrent()->id;
            $course = Course::query()->create($data);
            if ($subjectIds !== null && $structureType !== 'single') {
                $course->subjects()->sync($subjectIds);
            }
            if ($branchIds !== null) {
                $this->syncCourseBranches($course, $branchIds);
            }
            if ($certificateOnly) {
                // Certificate-only courses use one no-module stage in the standard exam and certificate workflow.
                $course->stages()->create([
                    'code' => substr((string) $course->code, 0, 245).'-CERT-01',
                    'name' => 'Certificate examination',
                    'sequence_number' => 1,
                    'duration_months' => 0,
                    'is_mandatory' => true,
                    'requires_exam' => true,
                    'certificate_enabled' => true,
                    'is_active' => true,
                ]);
            } elseif ($structureType === 'single') {
                $this->ensureSingleSemesterWithExam($course, $subjectIds ?? [], $singleRequiresExam);
            }
            $relations = ['subjects:id,code,name'];
            if (Schema::hasTable('course_branch')) {
                $relations[] = 'branches:id,institute_id,name';
            }
            $course->load($relations);
            if (! Schema::hasTable('course_branch')) {
                $course->setAttribute('branches', collect());
            }

            return $course;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateCourse(Course $course, array $data): Course
    {
        return DB::transaction(function () use ($course, $data): Course {
            // Serialize activation with certificate template mutations using the same course row lock.
            $course = Course::query()->lockForUpdate()->findOrFail($course->id);
            $subjectIds = $data['subject_ids'] ?? null;
            $branchIds = $data['branch_ids'] ?? null;
            $structureType = $data['structure_type'] ?? null;
            if (array_key_exists('certificate_only', $data)
                && (bool) $data['certificate_only'] !== (bool) $course->certificate_only) {
                throw ValidationException::withMessages(['certificate_only' => 'Course type cannot be changed after creation.']);
            }
            unset($data['certificate_only']);
            if ($course->certificate_only && is_array($subjectIds) && $subjectIds !== []) {
                throw ValidationException::withMessages(['subject_ids' => 'Certificate-only courses cannot have modules.']);
            }
            $singleRequiresExam = array_key_exists('single_requires_exam', $data)
                ? (bool) $data['single_requires_exam']
                : null;
            unset($data['subject_ids'], $data['branch_ids'], $data['institute_id'], $data['structure_type'], $data['single_requires_exam']);

            if (isset($data['status'])) {
                $data['is_active'] = $data['status'] === 'active';

                if ($data['status'] === 'discontinued') {
                    $data['is_available_for_enrollment'] = false;
                }
            } elseif (array_key_exists('is_active', $data)) {
                $data['status'] = $data['is_active'] ? 'active' : 'inactive';
            }

            $activating = ($data['status'] ?? null) === 'active'
                && ($course->getRawOriginal('status') !== 'active' || ! $course->is_active);
            $openingEnrollment = ! $course->is_available_for_enrollment && (bool) ($data['is_available_for_enrollment'] ?? false);
            app(CertificateCourseReadinessPolicy::class)->assertCanActivate($course, $activating, $openingEnrollment);
            if ($structureType === 'single'
                && $course->stages()->where('code', '!=', 'COURSE-SINGLE-SEMESTER')->exists()
                && DB::table('enrollments')->where('course_id', $course->id)->exists()) {
                throw ValidationException::withMessages([
                    'structure_type' => 'Course structure cannot change to a single semester after students are enrolled.',
                ]);
            }
            $course->update($data);
            if ($subjectIds !== null && $structureType !== 'single') {
                $currentSubjectIds = $course->subjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $requestedSubjectIds = collect($subjectIds)->map(fn ($id) => (int) $id)->sort()->values()->all();
                if ($course->enrollments()->exists() && $currentSubjectIds !== $requestedSubjectIds) {
                    throw ValidationException::withMessages([
                        'subject_ids' => 'Course module assignments cannot change after students are enrolled.',
                    ]);
                }
                $course->subjects()->sync($subjectIds);
            }
            if ($structureType === 'single') {
                $singleSemester = $course->stages()->where('code', 'COURSE-SINGLE-SEMESTER')->first();
                $currentSubjectIds = $singleSemester === null
                    ? $course->subjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->sort()->values()->all()
                    : $singleSemester->subjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $requestedSubjectIds = collect($subjectIds ?? [])->map(fn ($id) => (int) $id)->sort()->values()->all();
                if ($course->enrollments()->exists() && $currentSubjectIds !== $requestedSubjectIds) {
                    throw ValidationException::withMessages([
                        'subject_ids' => 'Course module assignments cannot change after students are enrolled.',
                    ]);
                }
            }
            if ($branchIds !== null) {
                if ($course->certificate_only && $course->enrollments()->exists()) {
                    $currentBranchIds = $course->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                    $requestedBranchIds = collect($branchIds)->map(fn ($id) => (int) $id)->sort()->values()->all();
                    if ($currentBranchIds !== $requestedBranchIds) {
                        throw ValidationException::withMessages(['branch_ids' => 'Branch assignments cannot change after certificate-only students are enrolled.']);
                    }
                }
                $this->syncCourseBranches($course, $branchIds);
            }
            if ($structureType === 'single') {
                $existingSingleStage = $course->stages()->where('code', 'COURSE-SINGLE-SEMESTER')->first();
                $requiresExam = $singleRequiresExam ?? (bool) ($existingSingleStage?->requires_exam ?? false);
                $this->ensureSingleSemesterWithExam($course, $subjectIds ?? [], $requiresExam);
            }
            $relations = ['subjects:id,code,name'];
            if (Schema::hasTable('course_branch')) {
                $relations[] = 'branches:id,institute_id,name';
            }
            $course->refresh()->load($relations);
            if (! Schema::hasTable('course_branch')) {
                $course->setAttribute('branches', $course->batches()->with('branch:id,institute_id,name')->get()->pluck('branch')->filter()->unique('id')->values());
            }

            return $course;
        });
    }

    /**
     * Delete an unused course and its catalog-only links.
     *
     * @return bool False when academic or financial history still references it.
     */
    public function deleteCourse(Course $course): bool
    {
        if ($course->stages()->exists() || $course->batches()->exists() || $course->enrollments()->exists()
            || $course->certificateTemplates()->exists()
            || $course->priceVersions()->exists() || $course->studentExpensePriceVersions()->exists()
            || $course->subjects()->exists()) {
            return false;
        }

        DB::transaction(function () use ($course): void {
            // Keep communication groups and memberships, but make the group independent
            // when its optional course link is removed.
            DB::table('communication_groups')
                ->where('course_id', $course->id)
                ->update(['course_id' => null, 'updated_at' => now()]);
            $course->delete();
        });

        return true;
    }

    /** @param array<string, mixed> $data */
    public function createBatch(array $data): Batch
    {
        $this->assertBatchBranchBelongsToCourse((int) $data['course_id'], (int) $data['branch_id'], true);
        $this->assertBranchAssignedToCourse((int) $data['course_id'], (int) $data['branch_id']);

        return Batch::query()->create($data)->load(['course:id,code,name', 'branch:id,name']);
    }

    /** @param array<string, mixed> $data */
    public function updateBatch(Batch $batch, array $data): Batch
    {
        $courseId = (int) ($data['course_id'] ?? $batch->course_id);
        $branchId = (int) ($data['branch_id'] ?? $batch->branch_id);
        $branchChanged = $courseId !== (int) $batch->course_id || $branchId !== (int) $batch->branch_id;
        $this->assertBatchBranchBelongsToCourse($courseId, $branchId, $branchChanged);
        if ($branchChanged) {
            $this->assertBranchAssignedToCourse($courseId, $branchId);
        }
        if ($batch->enrollments()->exists()
            && ($courseId !== (int) $batch->course_id || $branchId !== (int) $batch->branch_id)) {
            throw ValidationException::withMessages([
                'batch_id' => 'A batch with enrollments cannot be moved to another course or branch.',
            ]);
        }

        if (isset($data['capacity']) && (int) $data['capacity'] > 0) {
            $activeCount = $batch->currentlyEnrolledStudents()->count();

            if ((int) $data['capacity'] < $activeCount) {
                throw ValidationException::withMessages([
                    'capacity' => 'Capacity cannot be lower than the current active enrollment count.',
                ]);
            }
        }

        $batch->update($data);

        return $batch->refresh()->load(['course:id,code,name', 'branch:id,name']);
    }

    /** Return false when the batch is referenced by academic records or groups. */
    public function deleteBatch(Batch $batch): bool
    {
        if ($batch->enrollments()->exists() || $batch->studentStageRecords()->exists()) {
            return false;
        }

        DB::transaction(function () use ($batch): void {
            // Preserve any linked groups while removing the optional batch association.
            DB::table('communication_groups')
                ->where('batch_id', $batch->id)
                ->update(['batch_id' => null, 'updated_at' => now()]);
            $batch->delete();
        });

        return true;
    }

    /** @param array<string, mixed> $data */
    public function createStage(Course $course, array $data): CourseStage
    {
        return DB::transaction(function () use ($course, $data): CourseStage {
            if ($course->certificate_only) {
                throw ValidationException::withMessages(['course_id' => 'Certificate-only courses already have their required examination stage.']);
            }
            $subjectIds = $data['subject_ids'] ?? [];
            unset($data['subject_ids']);
            Course::query()->whereKey($course->id)->lockForUpdate()->firstOrFail();
            if ($course->enrollments()->exists()) {
                throw ValidationException::withMessages([
                    'course_id' => 'Academic stages cannot be added after students are enrolled in the course.',
                ]);
            }
            $this->assertStageSequenceAvailable($course, (int) $data['sequence_number']);

            $stage = $course->stages()->create($data);
            $stage->subjects()->sync($subjectIds);

            return $stage->load('subjects:id,code,name');
        });
    }

    /** @param array<string, mixed> $data */
    public function updateStage(CourseStage $stage, array $data): CourseStage
    {
        return DB::transaction(function () use ($stage, $data): CourseStage {
            $subjectIds = $data['subject_ids'] ?? null;
            unset($data['subject_ids']);
            $course = Course::query()->whereKey($stage->course_id)->lockForUpdate()->firstOrFail();
            if ($course->certificate_only) {
                throw ValidationException::withMessages(['stage' => 'The required certificate examination stage cannot be changed.']);
            }
            $structureFields = ['code', 'name', 'sequence_number', 'duration_months', 'is_mandatory', 'requires_exam', 'is_active'];
            $subjectAssignmentsChanged = $subjectIds !== null
                && $stage->subjects()->pluck('subjects.id')->map(fn ($id) => (int) $id)->sort()->values()->all()
                    !== collect($subjectIds)->map(fn ($id) => (int) $id)->sort()->values()->all();
            $structureChanged = collect($structureFields)->contains(
                fn (string $field): bool => array_key_exists($field, $data)
                    && $data[$field] !== $stage->getAttribute($field),
            );
            if ($course->enrollments()->exists() && ($structureChanged || $subjectAssignmentsChanged)) {
                throw ValidationException::withMessages([
                    'stage' => 'Academic stage structure cannot change after students are enrolled in the course.',
                ]);
            }

            if (isset($data['sequence_number'])) {
                $this->assertStageSequenceAvailable(
                    $course,
                    (int) $data['sequence_number'],
                    $stage->id,
                );
            }

            $stage->update($data);
            if ($subjectIds !== null) {
                $stage->subjects()->sync($subjectIds);
            }

            return $stage->refresh()->load('subjects:id,code,name');
        });
    }

    /** Keep stages referenced by student records; inactive stages no longer apply to new progress. */
    public function deleteStage(CourseStage $stage): bool
    {
        if ($stage->studentStageRecords()->exists() || $stage->course->enrollments()->exists()) {
            return false;
        }

        DB::transaction(function () use ($stage): void {
            // Remove stage-module links before deleting the stage protected by pivot foreign keys.
            $stage->subjects()->detach();
            $stage->delete();
        });

        return true;
    }

    public function assertStageBelongsToCourse(Course $course, CourseStage $stage): void
    {
        if ((int) $stage->course_id !== (int) $course->id) {
            throw ValidationException::withMessages([
                'stage' => 'The stage does not belong to this course.',
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    public function createSubject(array $data): Subject
    {
        return Subject::query()->create($data);
    }

    /** @param array<string, mixed> $data */
    public function updateSubject(Subject $subject, array $data): Subject
    {
        $subject->update($data);

        return $subject->refresh();
    }

    public function deleteSubject(Subject $subject): bool
    {
        if ($subject->courses()->exists() || $subject->courseStages()->exists() || $subject->teachers()->exists()) {
            return false;
        }

        DB::transaction(function () use ($subject): void {
            $subject->delete();
        });

        return true;
    }

    private function assertBatchBranchBelongsToCourse(int $courseId, int $branchId, bool $requireActive = false): void
    {
        $course = Course::query()->find($courseId);
        if ($course?->certificate_only) {
            throw ValidationException::withMessages(['course_id' => 'Certificate-only courses cannot have batches.']);
        }
        $courseInstituteId = $course?->institute_id;
        $branchQuery = Branch::query()->whereKey($branchId);
        if ($requireActive) {
            $branchQuery->where('is_active', true);
        }
        $branchInstituteId = $branchQuery->value('institute_id');

        if ($courseInstituteId === null || $branchInstituteId === null
            || (int) $courseInstituteId !== (int) ($this->instituteProfile->id() ?? 0)
            || (int) $courseInstituteId !== (int) $branchInstituteId) {
            throw ValidationException::withMessages([
                'branch_id' => $requireActive
                    ? 'Choose an active branch from the configured institute for a new batch.'
                    : 'The selected branch and course must belong to the configured institute.',
            ]);
        }

    }

    /** Sync explicit course availability after checking the institute relationship. */
    /** @param array<int, int|string> $branchIds */
    private function syncCourseBranches(Course $course, array $branchIds): void
    {
        if (! Schema::hasTable('course_branch')) {
            if ($branchIds !== []) {
                throw ValidationException::withMessages([
                    'branch_ids' => 'Course branch assignments require the course availability migration.',
                ]);
            }

            return;
        }

        $validBranchCount = Branch::query()
            ->whereIn('id', $branchIds)
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->count();
        if ($validBranchCount !== count($branchIds)) {
            throw ValidationException::withMessages([
                'branch_ids' => 'Every selected branch must belong to the course institute.',
            ]);
        }

        $course->branches()->sync($branchIds);
    }

    /** A new batch can only be scheduled at a branch where its course is offered. */
    private function assertBranchAssignedToCourse(int $courseId, int $branchId): void
    {
        if (Schema::hasTable('course_branch')
            && ! Course::query()->whereKey($courseId)->whereHas('branches', fn ($query) => $query->whereKey($branchId))->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => 'Assign the branch to the course before creating a batch for it.',
            ]);
        }
    }

    /** No-semester courses use one database semester to hold modules and its optional exam requirement. */
    private function ensureSingleSemesterWithExam(Course $course, array $subjectIds, bool $requiresExam): void
    {
        $stage = $course->stages()->where('code', 'COURSE-SINGLE-SEMESTER')->first();
        if ($stage === null) {
            foreach ($course->stages()->get() as $existingStage) {
                if ($existingStage->studentStageRecords()->exists()
                    || $existingStage->studentExpensePriceVersions()->exists()) {
                    throw ValidationException::withMessages([
                        'structure_type' => 'This course already has academic or fee history that prevents changing its structure.',
                    ]);
                }

                $existingStage->subjects()->detach();
                $existingStage->delete();
            }

            $stage = $course->stages()->create([
                'code' => 'COURSE-SINGLE-SEMESTER',
                'name' => 'Semester 1',
                'sequence_number' => 1,
                'duration_months' => max(1, (int) $course->duration_months),
                'description' => 'Single-semester course represented by one module semester.',
                'is_active' => true,
                'is_mandatory' => true,
                'requires_exam' => $requiresExam,
                'certificate_enabled' => false,
            ]);
        }

        if ((bool) $stage->requires_exam !== $requiresExam) {
            $stage->update(['requires_exam' => $requiresExam]);
        }
        $stage->subjects()->sync($subjectIds);

        if ($requiresExam) {
            $enrollments = DB::table('enrollments as e')
                ->join('batches as b', 'b.id', '=', 'e.batch_id')
                ->where('e.course_id', $course->id)
                ->whereIn('e.status', ['enrolled', 'ongoing'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')
                    ->from('student_stage_records')
                    ->whereColumn('student_stage_records.enrollment_id', 'e.id')
                    ->where('student_stage_records.course_stage_id', $stage->id))
                ->get(['e.id', 'e.batch_id', 'e.starts_on', 'b.starts_on as batch_starts_on']);

            foreach ($enrollments as $enrollment) {
                $startedOn = $enrollment->starts_on ?: $enrollment->batch_starts_on;
                $expectedCompletionOn = $startedOn === null
                    ? null
                    : \Illuminate\Support\Carbon::parse((string) $startedOn)
                        ->addMonthsNoOverflow(max(1, (int) $course->duration_months))
                        ->toDateString();
                $recordNow = now();
                $recordId = DB::table('student_stage_records')->insertGetId([
                    'enrollment_id' => $enrollment->id,
                    'course_stage_id' => $stage->id,
                    'batch_id' => $enrollment->batch_id,
                    'started_on' => $startedOn,
                    'expected_completion_on' => $expectedCompletionOn,
                    'completed_on' => null,
                    'status' => 'ongoing',
                    'notes' => null,
                    'created_at' => $recordNow,
                    'updated_at' => $recordNow,
                ]);
                DB::table('student_stage_histories')->insert([
                    'enrollment_id' => $enrollment->id,
                    'student_stage_record_id' => $recordId,
                    'actor_user_id' => auth()->id(),
                    'event_type' => 'created',
                    'old_values' => null,
                    'new_values' => json_encode([
                        'course_stage_id' => $stage->id,
                        'status' => 'ongoing',
                    ], JSON_THROW_ON_ERROR),
                    'reason' => 'Created the single-semester exam stage for an existing active enrollment.',
                    'created_at' => $recordNow,
                    'updated_at' => $recordNow,
                ]);
            }
        }
    }

    private function assertStageSequenceAvailable(Course $course, int $sequenceNumber, ?int $ignoreStageId = null): void
    {
        $stages = $course->stages()->where('sequence_number', $sequenceNumber);

        if ($ignoreStageId !== null) {
            $stages->whereKeyNot($ignoreStageId);
        }

        if ($stages->exists()) {
            throw ValidationException::withMessages([
                'sequence_number' => 'Each course stage must have a unique sequence number within its course.',
            ]);
        }
    }
}
