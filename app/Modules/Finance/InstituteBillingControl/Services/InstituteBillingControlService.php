<?php

namespace App\Modules\Finance\InstituteBillingControl\Services;

use App\Models\Finance\InstituteExpenseCategory;
use App\Models\Finance\InstituteExpensePriceVersion;
use App\Models\Finance\InstituteExpenseType;
use App\Models\Institute\Branch;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Manages institute billing catalog and appends effective-dated price history. */
class InstituteBillingControlService
{
    public function __construct(private readonly InstituteProfile $instituteProfile) {}

    /** Return one paginated category/item dataset with branch choices for this page. */
    public function index(?string $search, array $filters = []): array
    {
        $instituteId = $this->instituteProfile->id() ?? 0;
        $term = mb_strtolower(trim((string) $search));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 15)));
        $categoriesPage = max(1, (int) ($filters['categories_page'] ?? 1));
        $itemsPage = max(1, (int) ($filters['items_page'] ?? 1));
        $categoryQuery = InstituteExpenseType::query()->where('institute_id', $instituteId)
            ->when($term !== '', fn ($query) => $query->where(function ($categoryQuery) use ($term): void {
                $categoryQuery->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])
                    ->orWhereRaw('LOWER(code) LIKE ?', ['%'.$term.'%'])
                    ->orWhereHas('categories', fn ($items) => $items->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])->orWhereRaw('LOWER(code) LIKE ?', ['%'.$term.'%']));
            }))->withCount('categories')->orderBy('name');
        $categoryTotal = (clone $categoryQuery)->count();
        $categoriesPage = min($categoriesPage, max(1, (int) ceil($categoryTotal / $perPage)));
        $categoriesPaginator = $categoryQuery->paginate($perPage, ['*'], 'categories_page', $categoriesPage);
        $categories = $categoriesPaginator->getCollection()->map(fn (InstituteExpenseType $category): array => [
            'id' => $category->id, 'code' => $category->code, 'name' => $category->name,
            'description' => $category->description, 'is_active' => $category->is_active,
            'items_count' => (int) $category->categories_count,
        ])->values();
        $selectedCategoryId = (int) ($filters['category_id'] ?? 0);
        $selectedCategory = $selectedCategoryId > 0
            ? InstituteExpenseType::query()->where('institute_id', $instituteId)->find($selectedCategoryId)
            : null;
        if ($selectedCategory === null) {
            $selectedCategory = $categoriesPaginator->getCollection()->first();
            $selectedCategoryId = $selectedCategory?->id ?? 0;
        }

        $itemsQuery = InstituteExpenseCategory::query()
            ->when($selectedCategoryId > 0, fn ($query) => $query->where('institute_expense_type_id', $selectedCategoryId), fn ($query) => $query->whereRaw('1 = 0'))
            ->with(['priceVersions' => fn ($prices) => $prices->with('branch:id,name')->orderByDesc('effective_from')->orderByDesc('version_number')])
            ->when($term !== '', fn ($query) => $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])->orWhereRaw('LOWER(code) LIKE ?', ['%'.$term.'%'])->orWhereHas('expenseType', fn ($category) => $category->whereRaw('LOWER(name) LIKE ?', ['%'.$term.'%'])->orWhereRaw('LOWER(code) LIKE ?', ['%'.$term.'%']))))
            ->orderBy('name');
        $selectedItemsTotal = (clone $itemsQuery)->count();
        $itemsPage = min($itemsPage, max(1, (int) ceil($selectedItemsTotal / $perPage)));
        $itemsPaginator = $itemsQuery->paginate($perPage, ['*'], 'items_page', $itemsPage);
        $itemTotal = InstituteExpenseCategory::query()->whereHas('expenseType', fn ($query) => $query->where('institute_id', $instituteId))->count();

        return [
            'categories' => $categories,
            'items' => $itemsPaginator->getCollection()->map(fn (InstituteExpenseCategory $item): array => $this->itemData($item))->values(),
            'selected_category_id' => $selectedCategoryId > 0 ? $selectedCategoryId : null,
            'branches' => Branch::query()->where('institute_id', $instituteId)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'summary' => ['category_count' => $categoryTotal, 'item_count' => $itemTotal],
            'pagination' => [
                'categories' => $this->paginationMeta($categoriesPaginator->currentPage(), $categoriesPaginator->perPage(), $categoriesPaginator->total()),
                'items' => $this->paginationMeta($itemsPaginator->currentPage(), $itemsPaginator->perPage(), $itemsPaginator->total()),
            ],
        ];
    }

    private function paginationMeta(int $page, int $perPage, int $total): array
    {
        return ['current_page' => $page, 'last_page' => max(1, (int) ceil($total / $perPage)), 'per_page' => $perPage, 'total' => $total];
    }

    public function createCategory(array $data): InstituteExpenseType
    {
        $instituteId = $this->instituteProfile->id() ?? 0;
        $duplicate = InstituteExpenseType::query()->where('institute_id', $instituteId)->where(fn ($q) => $q->whereRaw('LOWER(code) = ?', [mb_strtolower(trim($data['code']))])->orWhereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))]))->exists();
        if ($duplicate) throw ValidationException::withMessages(['code' => 'A billing category with this code or name already exists.']);

        return InstituteExpenseType::query()->create(['institute_id' => $instituteId, 'code' => trim($data['code']), 'name' => trim($data['name']), 'description' => $data['description'] ?? null, 'is_active' => true]);
    }

    /** Create a billable item and its first approved price in one transaction. */
    public function createItem(InstituteExpenseType $category, array $data, int $approvedBy): array
    {
        $this->assertCategory($category);
        $this->assertBranchScope($data['branch_id'] ?? null);
        $duplicate = $category->categories()->where(fn ($q) => $q->whereRaw('LOWER(code) = ?', [mb_strtolower(trim($data['code']))])->orWhereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))]))->exists();
        if ($duplicate) throw ValidationException::withMessages(['code' => 'This billing category already has an item with the same code or name.']);

        return DB::transaction(function () use ($category, $data, $approvedBy): array {
            $item = $category->categories()->create(['code' => trim($data['code']), 'name' => trim($data['name']), 'description' => $data['description'] ?? null, 'is_active' => true]);
            $item->priceVersions()->create([
                'branch_id' => $data['branch_id'] ?? null, 'version_number' => 1,
                'amount' => $data['amount'], 'unit_name' => trim($data['unit_name']),
                'effective_from' => $data['effective_from'], 'effective_to' => null,
                'status' => 'approved', 'approved_by' => $approvedBy, 'approved_at' => now(),
                'notes' => 'Initial price set through Institute Billing Control.',
            ]);

            return $this->itemData($item->fresh(['priceVersions.branch:id,name']));
        });
    }

    /** Append a price version and close only overlapping earlier versions in the same scope. */
    public function createPriceVersion(InstituteExpenseCategory $item, array $data, int $approvedBy): array
    {
        $this->assertCategory($item->expenseType()->firstOrFail());
        $this->assertItem($item);
        $this->assertBranchScope($data['branch_id'] ?? null);
        $effectiveFrom = CarbonImmutable::parse($data['effective_from'])->startOfDay();

        return DB::transaction(function () use ($item, $data, $approvedBy, $effectiveFrom): array {
            InstituteExpenseCategory::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $versions = $item->priceVersions()->where('branch_id', $data['branch_id'] ?? null)
                ->where('status', 'approved')->lockForUpdate()->get();
            foreach ($versions as $version) {
                if ($version->effective_from->greaterThanOrEqualTo($effectiveFrom)) {
                    throw ValidationException::withMessages(['effective_from' => 'Choose a date after existing price versions in this price scope.']);
                }
                if ($version->effective_to === null || $version->effective_to->greaterThanOrEqualTo($effectiveFrom)) {
                    if ($version->effective_from->equalTo($effectiveFrom)) {
                        throw ValidationException::withMessages(['effective_from' => 'A price version already starts on this date. Choose a later date to preserve its history.']);
                    }
                    $version->update(['effective_to' => $effectiveFrom->subDay()->toDateString()]);
                }
            }

            $versionNumber = (int) $item->priceVersions()->where('branch_id', $data['branch_id'] ?? null)->max('version_number') + 1;
            $item->priceVersions()->create([
                'branch_id' => $data['branch_id'] ?? null, 'version_number' => $versionNumber,
                'amount' => $data['amount'], 'unit_name' => trim($data['unit_name']),
                'effective_from' => $effectiveFrom->toDateString(), 'effective_to' => null,
                'status' => 'approved', 'approved_by' => $approvedBy, 'approved_at' => now(),
                'notes' => $data['notes'] ?? 'Price updated through Institute Billing Control.',
            ]);

            return $this->itemData($item->fresh(['priceVersions.branch:id,name']));
        });
    }

    private function assertCategory(InstituteExpenseType $category): void
    {
        if ((int) $category->institute_id !== (int) ($this->instituteProfile->id() ?? 0)) abort(404);
    }

    private function assertItem(InstituteExpenseCategory $item): void
    {
        if ((int) $item->expenseType()->value('institute_id') !== (int) ($this->instituteProfile->id() ?? 0)) abort(404);
    }

    private function assertBranchScope(?int $branchId): void
    {
        if ($branchId !== null && ! Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Choose a branch from this institute.']);
        }
    }

    private function itemData(InstituteExpenseCategory $item): array
    {
        return ['id' => $item->id, 'category_id' => $item->institute_expense_type_id, 'code' => $item->code,
            'name' => $item->name, 'description' => $item->description, 'is_active' => $item->is_active,
            'price_versions' => $item->priceVersions->map(fn (InstituteExpensePriceVersion $price): array => [
                'id' => $price->id, 'version_number' => $price->version_number, 'amount' => (string) $price->amount,
                'unit_name' => $price->unit_name, 'branch_id' => $price->branch_id, 'branch_name' => $price->branch?->name,
                'effective_from' => $price->getRawOriginal('effective_from'), 'effective_to' => $price->getRawOriginal('effective_to'),
                'status' => $price->status,
            ])->values()];
    }
}
