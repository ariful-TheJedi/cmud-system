<?php

namespace App\Modules\Institute\ClassRoom\Services;

use App\Models\Institute\Branch;
use App\Models\Institute\Room;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Manage institute rooms, their seating, and their recorded machine inventory. */
class ClassRoomService
{
    public function __construct(private readonly InstituteProfile $instituteProfile) {}

    /** @return Collection<int, Room> */
    public function list(array $filters): Collection
    {
        return Room::query()->with('branch:id,name,code')
            ->whereHas('branch', fn ($query) => $query->where('institute_id', $this->instituteProfile->id() ?? 0))
            ->when(isset($filters['branch_id']), fn ($query) => $query->where('branch_id', $filters['branch_id']))
            ->when(isset($filters['is_active']), fn ($query) => $query->where('is_active', $filters['is_active']))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where(fn ($room) => $room
                ->where('name', 'like', '%'.trim($filters['search']).'%')
                ->orWhere('code', 'like', '%'.trim($filters['search']).'%')))
            ->orderBy('branch_id')->orderBy('name')->get();
    }

    /** List branches available for room assignment to the current user. */
    public function options(): array
    {
        return Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)
            ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])->all();
    }

    /** Return one room inside the configured institute and the user's assigned branches. */
    public function find(int $id): Room
    {
        return $this->roomQuery()->with('branch:id,name,code')->findOrFail($id);
    }

    /** Create a room after validating its branch boundary. */
    public function create(array $data): Room
    {
        $branch = $this->assertBranch((int) $data['branch_id']);
        $data['branch_id'] = $branch->id;
        $data['machines'] = $data['machines'] ?? [];
        $data['is_active'] = $data['is_active'] ?? true;

        return DB::transaction(fn () => Room::query()->create($data)->load('branch:id,name,code'));
    }

    /** Replace editable room details while keeping institute and branch scoping intact. */
    public function update(int $id, array $data): Room
    {
        $data['machines'] = $data['machines'] ?? [];

        return DB::transaction(function () use ($id, $data): Room {
            $room = $this->roomQuery()->lockForUpdate()->findOrFail($id);
            $branch = $this->assertBranch((int) $data['branch_id']);
            if ((int) $room->branch_id !== (int) $branch->id && $room->assets()->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'Move or unassign this room’s assets before changing its branch.']);
            }
            $data['branch_id'] = $branch->id;
            $room->update($data);

            return $room->refresh()->load('branch:id,name,code');
        });
    }

    /** Delete an unused room; inventory locations must remain valid. */
    public function delete(int $id): void
    {
        $room = $this->roomQuery()->withCount('assets')->findOrFail($id);
        if ($room->assets_count > 0) {
            throw ValidationException::withMessages(['room' => 'This room has assigned assets. Mark it inactive instead of deleting it.']);
        }

        $room->delete();
    }

    /** Resolve a room only inside the configured institute and assigned branches. */
    /** @return Builder<Room> */
    private function roomQuery(): Builder
    {
        return Room::query()->whereHas('branch', fn ($query) => $query->where('institute_id', $this->instituteProfile->id() ?? 0));
    }

    /** Confirm that a target branch belongs to this institute and is visible to this user. */
    private function assertBranch(int $branchId): Branch
    {
        return Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->findOrFail($branchId);
    }
}
