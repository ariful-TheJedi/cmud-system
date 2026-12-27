<?php

namespace App\Modules\Academy\Services\ClassRoutine;

use App\Models\Academy\ClassRoutine;
use App\Models\Academy\Subject;
use App\Models\Academy\Teacher;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Own institute-scoped persistence and schedule rules for weekly routines. */
class ClassRoutineService
{
    public function __construct(private readonly InstituteProfile $instituteProfile) {}

    /** @return array{teachers: list<array{value: string, label: string, modules: list<array{value: string, label: string}>}>, modules: list<array{value: string, label: string}>} */
    public function options(): array
    {
        return [
            'modules' => Subject::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->pluck('name')
                ->unique()
                ->values()
                ->map(fn (string $name): array => ['value' => $name, 'label' => $name])
                ->all(),
            'teachers' => Teacher::query()
                ->where('institute_id', $this->instituteProfile->id() ?? 0)
                ->where('is_active', true)
                ->with(['subjects' => fn ($query) => $query
                    ->where('subjects.is_active', true)
                    ->where('subject_teacher.is_active', true)])
                ->orderBy('full_name')
                ->get(['id', 'full_name'])
                ->groupBy('full_name')
                ->map(fn (Collection $teachers, string $name): array => [
                    'value' => $name,
                    'label' => $name,
                    'modules' => $teachers->flatMap(fn (Teacher $teacher) => $teacher->subjects)
                        ->sortBy('name')
                        ->pluck('name')
                        ->unique()
                        ->values()
                        ->map(fn (string $module): array => ['value' => $module, 'label' => $module])
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    /** @param array<string, mixed> $filters @return Collection<int, ClassRoutine> */
    public function list(array $filters): Collection
    {
        return ClassRoutine::query()
            ->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->when(isset($filters['start_date']), fn ($query) => $query->whereDate('start_date', $filters['start_date']))
            ->when(isset($filters['date_from']), fn ($query) => $query->whereDate('start_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn ($query) => $query->whereDate('start_date', '<=', $filters['date_to']))
            ->when(isset($filters['routine_type']), fn ($query) => $query->where('routine_type', $filters['routine_type']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('start_date')
            ->orderBy('routine_type')
            ->orderBy('status')
            ->get();
    }

    /** Return one routine only when it belongs to the configured institute. */
    public function find(int $id): ClassRoutine
    {
        return $this->scopedQuery()->findOrFail($id);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, ?int $userId): ClassRoutine
    {
        $this->validateEntries($data);
        // New routines always enter the archive as drafts; publication is a separate archive action.
        $data['status'] = 'draft';

        return DB::transaction(function () use ($data, $userId): ClassRoutine {
            $data['institute_id'] = $this->instituteProfile->requireCurrent()->id;
            $data['created_by'] = $userId;
            $data['published_at'] = $data['status'] === 'published' ? now() : null;
            $this->assertNoDuplicate($data['start_date'], $data['routine_type'], $data['status']);

            return ClassRoutine::query()->create($data);
        });
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): ClassRoutine
    {
        $this->validateEntries($data);

        return DB::transaction(function () use ($id, $data): ClassRoutine {
            $routine = $this->scopedQuery()->lockForUpdate()->findOrFail($id);
            // Published routines are immutable in status. A draft can be published from the archive,
            // while routine editor saves preserve whichever status was already stored.
            $data['status'] = $routine->status === 'published' ? 'published' : ($data['status'] === 'published' ? 'published' : 'draft');
            $this->assertNoDuplicate($data['start_date'], $data['routine_type'], $data['status'], $routine->id);
            $data['published_at'] = $data['status'] === 'published'
                ? ($routine->status === 'published' ? $routine->published_at : now())
                : null;
            $routine->update($data);

            return $routine->refresh();
        });
    }

    /** Delete one institute-scoped weekly routine. */
    public function delete(int $id): void
    {
        $this->scopedQuery()->findOrFail($id)->delete();
    }

    /** Ensure sessions belong to the saved routine's type and seven-day week. */
    private function validateEntries(array &$data): void
    {
        // Normalize optional portions so clients may submit null, an empty object, or populated fields.
        foreach ($data['entries'] as &$entry) {
            foreach (['theory', 'practical'] as $portion) {
                $entry[$portion] = array_merge([
                    'room_number' => '',
                    'start_time' => '',
                    'end_time' => '',
                    'teacher' => '',
                    'patient' => '',
                ], is_array($entry[$portion] ?? null) ? $entry[$portion] : []);
                foreach ($entry[$portion] as $field => $value) {
                    $entry[$portion][$field] = $value ?? '';
                }
            }
        }
        unset($entry);

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date']);
        $end = $start->addDays(6);
        foreach ($data['entries'] as $index => $entry) {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $entry['date']);
            foreach (['theory', 'practical'] as $portion) {
                $sessionStart = $entry[$portion]['start_time'];
                $sessionEnd = $entry[$portion]['end_time'];
                if ((bool) $sessionStart !== (bool) $sessionEnd) {
                    throw ValidationException::withMessages([
                        "entries.{$index}.{$portion}.end_time" => 'Enter both a start time and an end time for this session.',
                    ]);
                }
                if ($sessionStart !== '' && $sessionEnd !== '' && $sessionEnd <= $sessionStart) {
                    throw ValidationException::withMessages([
                        "entries.{$index}.{$portion}.end_time" => 'The end time must be later than the start time.',
                    ]);
                }
            }
            if ($entry['routine_type'] !== $data['routine_type']) {
                throw ValidationException::withMessages([
                    "entries.{$index}.routine_type" => 'Every class must match the routine type.',
                ]);
            }
            if ($date->lt($start) || $date->gt($end)) {
                throw ValidationException::withMessages([
                    "entries.{$index}.date" => 'Class dates must fall within the selected routine week.',
                ]);
            }
        }
    }

    /** Build the institute boundary once so all record operations share it. */
    private function scopedQuery(): Builder
    {
        return ClassRoutine::query()->where('institute_id', $this->instituteProfile->id() ?? 0);
    }

    /** Enforce one routine type/status record per week with a client-readable conflict response. */
    private function assertNoDuplicate(string $startDate, string $routineType, string $status, ?int $exceptId = null): void
    {
        $duplicateExists = $this->scopedQuery()
            ->whereDate('start_date', $startDate)
            ->where('routine_type', $routineType)
            ->where('status', $status)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->exists();

        if ($duplicateExists) {
            throw new ConflictHttpException('A routine with this type and status already exists for the selected week.');
        }
    }
}
