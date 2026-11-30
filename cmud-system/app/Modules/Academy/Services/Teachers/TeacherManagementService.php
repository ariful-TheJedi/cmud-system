<?php

namespace App\Modules\Academy\Services\Teachers;

use App\Models\Academy\Teacher;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Persistence and relationship management for Academy teacher records. */
class TeacherManagementService
{
    /** Return teachers with their institute, optional stuff profile, modules, and branches. */
    /** @return LengthAwarePaginator<int, Teacher> */
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Teacher::query()
            ->with(['institute:id,name', 'stuff:id,stuff_code,full_name', 'subjects:id,code,name', 'subjects.courses:id,code,name', 'subjects.courseStages:id,course_id,code,name', 'subjects.courseStages.course:id,code,name', 'branches:id,name'])
            ->orderBy('full_name')
            ->paginate($perPage);
    }

    /** Return one teacher with the relationships used by the management API. */
    public function find(Teacher $teacher): Teacher
    {
        return $teacher->load(['institute:id,name', 'stuff:id,stuff_code,full_name', 'subjects:id,code,name', 'subjects.courses:id,code,name', 'subjects.courseStages:id,course_id,code,name', 'subjects.courseStages.course:id,code,name', 'branches:id,name']);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, ?UploadedFile $photo = null): Teacher
    {
        unset($data['photo']);
        $photoPath = $this->storePhoto($photo);

        try {
            $teacherId = DB::transaction(function () use ($data, $photoPath): int {
                $subjectAssignments = $data['subject_assignments'] ?? [];
                $branchIds = $data['branch_ids'] ?? [];
                unset($data['subject_assignments'], $data['branch_ids']);

                $teacher = Teacher::query()->create([...$data, ...($photoPath ? ['photo_path' => $photoPath] : [])]);
                $this->syncSubjectAssignments($teacher, $subjectAssignments);
                $teacher->branches()->sync($branchIds);

                return $teacher->id;
            });
        } catch (\Throwable $exception) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            throw $exception;
        }

        return $this->find(Teacher::query()->findOrFail($teacherId));
    }

    /** @param array<string, mixed> $data */
    public function update(Teacher $teacher, array $data, ?UploadedFile $photo = null): Teacher
    {
        unset($data['photo']);
        $newPhotoPath = $this->storePhoto($photo);
        $oldPhotoPath = null;

        try {
            $teacherId = DB::transaction(function () use ($teacher, $data, $newPhotoPath, &$oldPhotoPath): int {
                $subjectAssignments = $data['subject_assignments'] ?? null;
                $branchIds = $data['branch_ids'] ?? null;
                unset($data['subject_assignments'], $data['branch_ids']);

                $teacher = Teacher::query()->lockForUpdate()->findOrFail($teacher->id);
                $oldPhotoPath = $teacher->photo_path;
                if ($newPhotoPath) {
                    $data['photo_path'] = $newPhotoPath;
                }
                $teacher->update($data);
                if ($subjectAssignments !== null) {
                    $this->syncSubjectAssignments($teacher, $subjectAssignments);
                }
                if ($branchIds !== null) {
                    $teacher->branches()->sync($branchIds);
                }

                return $teacher->id;
            });
        } catch (\Throwable $exception) {
            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }

            throw $exception;
        }

        // Remove the previous image only after the replacement has committed.
        if ($newPhotoPath && filled($oldPhotoPath) && $oldPhotoPath !== $newPhotoPath) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        return $this->find(Teacher::query()->findOrFail($teacherId));
    }

    /** Delete a teacher only when no teaching assignments or expenses reference it. */
    public function delete(Teacher $teacher): bool
    {
        if ($teacher->subjects()->exists() || $teacher->instituteExpenses()->exists()) {
            return false;
        }

        return DB::transaction(function () use ($teacher): bool {
            // Branch links have no history of their own, so remove them with the teacher profile.
            $teacher->branches()->detach();

            return (bool) $teacher->delete();
        });
    }

    /**
     * Replace subject assignment rows while preserving the pivot's teaching metadata.
     * The request validator ensures subject IDs are distinct before this method runs.
     *
     * @param  list<array{subject_id:int, teaching_role?:string|null, is_active?:bool, notes?:string|null}>  $assignments
     */
    private function syncSubjectAssignments(Teacher $teacher, array $assignments): void
    {
        $syncData = [];
        foreach ($assignments as $assignment) {
            $syncData[$assignment['subject_id']] = [
                'teaching_role' => $assignment['teaching_role'] ?? null,
                'is_active' => $assignment['is_active'] ?? true,
                'notes' => $assignment['notes'] ?? null,
            ];
        }

        $teacher->subjects()->sync($syncData);
    }

    /** Store optional teacher portraits on the configured public media disk. */
    private function storePhoto(?UploadedFile $photo): ?string
    {
        if (! $photo) {
            return null;
        }

        $path = $photo->store('academy/teacher-photos', 'public');
        if (! is_string($path)) {
            throw ValidationException::withMessages(['photo' => 'The uploaded teacher photo could not be stored.']);
        }

        return $path;
    }
}
