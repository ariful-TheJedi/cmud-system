<?php

namespace App\Modules\Finance\Services;

use App\Models\Finance\StudentExpensePriceVersion;
use App\Models\Finance\StudentExpenseType;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Global student expense items and effective-dated prices. */
class StudentExpenseControlService
{
    private const PRICE_VERSION_RELATIONS = [
        'priceVersions.approver:id,name',
        'priceVersions.branch:id,name',
        'priceVersions.course:id,name',
        'priceVersions.courseStage:id,name',
    ];

    public function index(): array
    {
        return StudentExpenseType::query()->with(self::PRICE_VERSION_RELATIONS)->orderBy('name')->get()
            ->map(fn (StudentExpenseType $item): array => $this->itemData($item))->all();
    }

    /** The initial item and price either both succeed or both roll back. */
    public function saveType(?int $id, array $data, int $userId): array
    {
        try {
            return DB::transaction(function () use ($id, $data, $userId): array {
                $item = $id === null ? new StudentExpenseType : $this->lockItem($id);
                if ($id === null) {
                    $item->code = $this->nextCode();
                }
                $item->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $data['is_active']])->save();
                if ($id === null) {
                    $this->writePrice($item, null, $data, $userId);
                }

                return $this->itemData($item->load(self::PRICE_VERSION_RELATIONS));
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Could not allocate an expense code. Please retry.']);
        }
    }

    /** Allocate a four-digit serial inside the same transaction as the item and its first price. */
    private function nextCode(): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            // A transaction-scoped lock also serializes the very first insert when no item row exists yet.
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [434900, 1]);
        }

        $maximum = 0;
        foreach (DB::table('student_expense_types')->whereRaw('LOWER(code) LIKE ?', ['stuexp____'])->pluck('code') as $code) {
            if (preg_match('/^stuexp([0-9]{4})$/i', $code, $matches)) {
                $maximum = max($maximum, (int) $matches[1]);
            }
        }
        if ($maximum >= 9999) {
            throw ValidationException::withMessages(['code' => 'The four-digit expense code range is exhausted.']);
        }

        return 'stuexp'.str_pad((string) ($maximum + 1), 4, '0', STR_PAD_LEFT);
    }

    public function savePrice(int $itemId, ?int $priceId, array $data, int $userId): array
    {
        return DB::transaction(function () use ($itemId, $priceId, $data, $userId): array {
            $item = $this->lockItem($itemId);
            $this->assertActive($item);
            $price = $priceId === null ? null : $item->priceVersions()->whereKey($priceId)->firstOrFail();
            if ($price !== null) {
                $this->assertDraft($price);
            }
            $this->writePrice($item, $price, $data, $userId);

            return $this->itemData($item->load(self::PRICE_VERSION_RELATIONS));
        });
    }

    public function approvePrice(int $itemId, int $priceId, int $userId): array
    {
        return DB::transaction(function () use ($itemId, $priceId, $userId): array {
            $item = $this->lockItem($itemId);
            $this->assertActive($item);
            $price = $item->priceVersions()->whereKey($priceId)->firstOrFail();
            $this->assertDraft($price);
            $this->activatePrice($item, $price, $userId);

            return $this->itemData($item->load(self::PRICE_VERSION_RELATIONS));
        });
    }

    private function lockItem(int $id): StudentExpenseType
    {
        // Serializing mutations on the parent keeps version allocation and date boundaries consistent.
        return StudentExpenseType::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function assertActive(StudentExpenseType $item): void
    {
        if (! $item->is_active) {
            throw ValidationException::withMessages(['is_active' => 'Activate this expense type before adding or approving prices.']);
        }
    }

    private function assertDraft(StudentExpensePriceVersion $price): void
    {
        if ($price->status !== 'draft' || $price->expenses()->exists()) {
            throw ValidationException::withMessages(['status' => 'Approved or billed price versions cannot be edited. Add a new version instead.']);
        }
    }

    private function writePrice(StudentExpenseType $item, ?StudentExpensePriceVersion $price, array $data, int $userId): void
    {
        $price ??= new StudentExpensePriceVersion(['student_expense_type_id' => $item->id,
            'version_number' => ((int) $item->priceVersions()->max('version_number')) + 1]);
        $price->fill(['branch_id' => null, 'course_id' => null, 'course_stage_id' => null,
            'amount' => $data['amount'], 'effective_from' => $data['effective_from'], 'effective_to' => $data['effective_to'] ?? null,
            'status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'notes' => $data['notes'] ?? null])->save();
        if ($data['status'] === 'approved') {
            $this->activatePrice($item, $price, $userId);
        }
    }

    /** Use inclusive periods: close the predecessor, and stop before any later approved version. */
    private function activatePrice(StudentExpenseType $item, StudentExpensePriceVersion $price, int $userId): void
    {
        $from = CarbonImmutable::parse($price->effective_from->toDateString(), 'Asia/Dhaka');
        if ($from->lessThan(CarbonImmutable::today('Asia/Dhaka'))) {
            throw ValidationException::withMessages(['effective_from' => 'Choose today or a future date before approving this price.']);
        }
        $approved = $item->priceVersions()->where('status', 'approved')->get();
        if ($approved->contains(fn ($version) => $version->effective_from->toDateString() === $from->toDateString())) {
            throw ValidationException::withMessages(['effective_from' => 'An approved price already starts on this date. Choose another date.']);
        }
        $next = $approved->filter(fn ($version) => $version->effective_from->toDateString() > $from->toDateString())->sortBy('effective_from')->first();
        $boundary = $next ? CarbonImmutable::parse($next->effective_from->toDateString())->subDay()->toDateString() : null;
        if ($boundary && $price->effective_to && $price->effective_to->toDateString() > $boundary) {
            throw ValidationException::withMessages(['effective_to' => 'This price must end by '.$boundary.', before the next approved version.']);
        }
        foreach ($approved as $previous) {
            if ($previous->effective_from->toDateString() < $from->toDateString()
                && ($previous->effective_to === null || $previous->effective_to->toDateString() >= $from->toDateString())) {
                $previous->update(['effective_to' => $from->subDay()->toDateString()]);
            }
        }
        $price->update(['status' => 'approved', 'effective_to' => $price->effective_to?->toDateString() ?? $boundary,
            'approved_by' => $userId, 'approved_at' => now()]);
    }

    private function itemData(StudentExpenseType $item): array
    {
        return ['id' => $item->id, 'code' => $item->code, 'name' => $item->name,
            'description' => $item->description ?? '', 'is_active' => $item->is_active,
            'price_versions' => $item->priceVersions->sortByDesc('version_number')->values()->map(fn ($price): array => [
                'id' => $price->id, 'student_expense_type_id' => $item->id, 'version_number' => $price->version_number,
                'amount' => (string) $price->amount, 'effective_from' => $price->effective_from->toDateString(),
                'effective_to' => $price->effective_to?->toDateString(), 'status' => $price->status,
                'branch_id' => $price->branch_id, 'branch_name' => $price->branch?->name,
                'course_id' => $price->course_id, 'course_name' => $price->course?->name,
                'course_stage_id' => $price->course_stage_id, 'course_stage_name' => $price->courseStage?->name,
                'approved_by' => $price->approver?->name, 'approved_at' => $price->approved_at?->toIso8601String(), 'notes' => $price->notes ?? '',
            ])->all()];
    }
}
