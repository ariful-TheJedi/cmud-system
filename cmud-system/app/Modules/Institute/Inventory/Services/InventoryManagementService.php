<?php

namespace App\Modules\Institute\Inventory\Services;

use App\Models\Institute\Asset;
use App\Models\Institute\AssetCategory;
use App\Models\Institute\AssetMovement;
use App\Models\Institute\Branch;
use App\Models\Institute\Room;
use App\Models\Institute\Stock;
use App\Models\Institute\StockCategory;
use App\Models\Institute\StockMovement;
use App\Models\Institute\StockPriceVersion;
use App\Models\Security\User;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Owns inventory branch scoping and transactional stock and asset workflows. */
class InventoryManagementService
{
    public function __construct(private readonly InstituteProfile $instituteProfile) {}

    /** Return a combined page dataset with server-paginated resource lists and filter options. */
    public function overview(array $filters): array
    {
        $branchIds = Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->pluck('id');
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 15)));
        $stocksPage = max(1, (int) ($filters['stocks_page'] ?? 1));
        $assetsPage = max(1, (int) ($filters['assets_page'] ?? 1));
        $movementsPage = max(1, (int) ($filters['movements_page'] ?? 1));
        $stockQuery = Stock::query()->with(['branch:id,name', 'stockCategory:id,name'])
            ->whereIn('branch_id', $branchIds)->where('is_active', true)
            ->when(filled($filters['branch_id'] ?? null), fn ($query) => $query->where('branch_id', $filters['branch_id']))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where(fn ($q) => $q->whereRaw('LOWER(item_name) LIKE ?', ['%'.mb_strtolower(trim($filters['search'])).'%'])->orWhereRaw('LOWER(item_code) LIKE ?', ['%'.mb_strtolower(trim($filters['search'])).'%'])))
            ->orderBy('item_name');
        $stockTotal = (clone $stockQuery)->count();
        $lowStockCount = (clone $stockQuery)->whereColumn('quantity_on_hand', '<=', 'reorder_level')->count();
        $stocksPage = min($stocksPage, max(1, (int) ceil($stockTotal / $perPage)));
        $stocks = $stockQuery->paginate($perPage, ['*'], 'stocks_page', $stocksPage);
        $assetQuery = Asset::query()->with(['branch:id,name', 'room:id,name', 'assetCategory:id,name'])
            ->whereIn('branch_id', $branchIds)
            ->when(filled($filters['branch_id'] ?? null), fn ($query) => $query->where('branch_id', $filters['branch_id']))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower(trim($filters['search'])).'%'])->orWhereRaw('LOWER(asset_code) LIKE ?', ['%'.mb_strtolower(trim($filters['search'])).'%'])))
            ->orderBy('name');
        $assetTotal = (clone $assetQuery)->count();
        $assetsPage = min($assetsPage, max(1, (int) ceil($assetTotal / $perPage)));
        $assets = $assetQuery->paginate($perPage, ['*'], 'assets_page', $assetsPage);

        $stockMoves = StockMovement::query()->with(['stock:id,branch_id,item_code,item_name,unit', 'sourceBranch:id,name', 'destinationBranch:id,name', 'recorder:id,name'])
            ->whereHas('stock', fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->orderByDesc('movement_date')->limit(100)->get()->map(fn (StockMovement $move): array => [
                'id' => 'stock-'.$move->id, 'kind' => 'stock', 'item_code' => $move->stock->item_code,
                'item_name' => $move->stock->item_name, 'movement_type' => $move->movement_type,
                'quantity' => $move->quantity, 'unit' => $move->stock->unit, 'reason' => $move->reason,
                'source_branch_id' => $move->source_branch_id, 'destination_branch_id' => $move->destination_branch_id,
                // Older ledger rows may not have source/destination branch IDs; use their stock item's branch.
                'resource_branch_id' => $move->stock->branch_id,
                'source_branch' => $move->sourceBranch?->name, 'destination_branch' => $move->destinationBranch?->name,
                'recorded_by' => $move->recorder?->name, 'movement_date' => $move->movement_date,
            ]);
        $assetMoves = AssetMovement::query()->with(['asset:id,asset_code,name,unit', 'sourceBranch:id,name', 'destinationBranch:id,name', 'recorder:id,name'])
            ->whereHas('asset', fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->orderByDesc('movement_date')->limit(100)->get()->map(fn (AssetMovement $move): array => [
                'id' => 'asset-'.$move->id, 'kind' => 'asset', 'item_code' => $move->asset->asset_code,
                'item_name' => $move->asset->name, 'movement_type' => $move->movement_type,
                'quantity' => 1, 'unit' => $move->asset->unit, 'reason' => $move->reason,
                'source_branch_id' => $move->source_branch_id, 'destination_branch_id' => $move->destination_branch_id,
                // Older asset movement rows without branch endpoints use the asset's current branch.
                'resource_branch_id' => $move->asset->branch_id,
                'source_branch' => $move->sourceBranch?->name, 'destination_branch' => $move->destinationBranch?->name,
                'recorded_by' => $move->recorder?->name, 'movement_date' => $move->movement_date,
            ]);
        $movementSearch = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $movementRows = $stockMoves->concat($assetMoves)
            ->filter(function (array $movement) use ($filters, $movementSearch): bool {
                $branchMatches = ! filled($filters['branch_id'] ?? null)
                    || (int) $movement['source_branch_id'] === (int) $filters['branch_id']
                    || (int) $movement['destination_branch_id'] === (int) $filters['branch_id']
                    || ($movement['source_branch_id'] === null
                        && $movement['destination_branch_id'] === null
                        && (int) $movement['resource_branch_id'] === (int) $filters['branch_id']);
                $searchable = mb_strtolower(implode(' ', [
                    $movement['item_name'], $movement['item_code'], $movement['reason'],
                    $movement['source_branch'] ?? '', $movement['destination_branch'] ?? '',
                    $movement['recorded_by'] ?? '', $movement['movement_type'],
                ]));

                return $branchMatches && ($movementSearch === '' || str_contains($searchable, $movementSearch));
            })
            ->sortByDesc('movement_date')->take(100)->values();
        $movementTotal = $movementRows->count();
        $movements = $this->paginateCollection($movementRows, $perPage, $movementsPage);

        return [
            'stocks' => $stocks->getCollection()->map(fn (Stock $stock): array => $this->stockData($stock))->values(),
            'assets' => $assets->getCollection()->map(fn (Asset $asset): array => $this->assetData($asset))->values(),
            'movements' => $movements['data'],
            'pagination' => [
                'stocks' => $this->paginationMeta($stocks->currentPage(), $stocks->perPage(), $stocks->total()),
                'assets' => $this->paginationMeta($assets->currentPage(), $assets->perPage(), $assets->total()),
                'movements' => $movements['meta'],
            ],
            'summary' => [
                'stock_items' => $stockTotal, 'asset_count' => $assetTotal,
                'low_stock_count' => $lowStockCount,
                'movement_count' => $movementTotal,
            ],
            'branches' => Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->orderBy('name')->get(['id', 'name']),
            'options' => $this->options(),
        ];
    }

    /** @return array{data: Collection<int, array>, meta: array{current_page: int, last_page: int, per_page: int, total: int}} */
    private function paginateCollection(Collection $items, int $perPage, int $page): array
    {
        $meta = $this->paginationMeta($page, $perPage, $items->count());
        $currentPage = min($page, $meta['last_page']);
        $meta['current_page'] = $currentPage;

        return ['data' => $items->forPage($currentPage, $perPage)->values(), 'meta' => $meta];
    }

    /** @return array{current_page: int, last_page: int, per_page: int, total: int} */
    private function paginationMeta(int $page, int $perPage, int $total): array
    {
        return [
            'current_page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'per_page' => $perPage,
            'total' => $total,
        ];
    }

    /** Supply category and branch choices for the inventory forms. */
    public function options(): array
    {
        return [
            'branches' => Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stock_categories' => StockCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'asset_categories' => AssetCategory::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'rooms' => Room::query()->whereHas('branch', fn ($query) => $query->where('institute_id', $this->instituteProfile->id() ?? 0))->where('is_active', true)->orderBy('name')->get(['id', 'branch_id', 'name']),
        ];
    }

    /** Register a stock item and optionally record its opening quantity. */
    public function createStock(array $data, User $actor): array
    {
        $this->assertBranch($data['branch_id']);
        if (! empty($data['stock_category_id'])) StockCategory::query()->findOrFail($data['stock_category_id']);

        return DB::transaction(function () use ($data, $actor): array {
            $stock = Stock::query()->create([
                'branch_id' => $data['branch_id'], 'stock_category_id' => $data['stock_category_id'] ?? null,
                'item_code' => trim($data['item_code']), 'item_name' => trim($data['item_name']), 'unit' => trim($data['unit']),
                'quantity_on_hand' => 0, 'reorder_level' => $data['reorder_level'] ?? 0, 'is_active' => true, 'notes' => $data['notes'] ?? null,
            ]);
            if ((float) ($data['starting_quantity'] ?? 0) > 0) {
                $this->recordStockMove($stock, 'opening_balance', (float) $data['starting_quantity'], (float) ($data['unit_cost'] ?? 0), 'Opening balance', $actor, now(), null, null, (int) $stock->branch_id);
                $stock->increment('quantity_on_hand', (float) $data['starting_quantity']);
            }

            return $this->stockData($stock->fresh(['branch:id,name', 'stockCategory:id,name']));
        });
    }

    /** Apply a receipt, issue, or paired branch transfer with a transaction-safe balance. */
    public function moveStock(Stock $stock, array $data, User $actor): array
    {
        $this->assertStock($stock);

        return DB::transaction(function () use ($stock, $data, $actor): array {
            $source = Stock::query()->lockForUpdate()->findOrFail($stock->id);
            $quantity = (float) $data['quantity'];
            $type = $data['movement_type'];
            $cost = array_key_exists('unit_cost', $data) ? (float) $data['unit_cost'] : (float) (StockPriceVersion::query()->where('stock_id', $source->id)->orderByDesc('version_number')->value('unit_cost') ?? 0);
            $date = $data['movement_date'] ?? now();

            if ($type === 'remove' && (float) $source->quantity_on_hand < $quantity) {
                throw ValidationException::withMessages(['quantity' => 'There is not enough stock available for this issue.']);
            }

            if ($type === 'transfer') {
                $destinationBranch = $this->assertBranch((int) $data['destination_branch_id']);
                if ((int) $destinationBranch->id === (int) $source->branch_id) throw ValidationException::withMessages(['destination_branch_id' => 'Choose a different branch for transfer.']);
                if ((float) $source->quantity_on_hand < $quantity) throw ValidationException::withMessages(['quantity' => 'There is not enough stock available for this transfer.']);
                $target = Stock::query()->firstOrCreate(
                    ['branch_id' => $destinationBranch->id, 'item_code' => $source->item_code],
                    ['stock_category_id' => $source->stock_category_id, 'item_name' => $source->item_name, 'unit' => $source->unit, 'quantity_on_hand' => 0, 'reorder_level' => $source->reorder_level, 'is_active' => true, 'notes' => $source->notes],
                );
                $transactionKey = (string) Str::uuid();
                $this->recordStockMove($source, 'transfer_out', $quantity, $cost, $data['reason'], $actor, $date, $data['notes'] ?? null, (int) $source->branch_id, (int) $destinationBranch->id, $transactionKey);
                $this->recordStockMove($target, 'transfer_in', $quantity, $cost, $data['reason'], $actor, $date, $data['notes'] ?? null, (int) $source->branch_id, (int) $destinationBranch->id);
                $source->decrement('quantity_on_hand', $quantity);
                $target->increment('quantity_on_hand', $quantity);

                return ['source' => $this->stockData($source->fresh(['branch:id,name', 'stockCategory:id,name'])), 'destination' => $this->stockData($target->fresh(['branch:id,name', 'stockCategory:id,name']))];
            }

            $movementType = $type === 'add' ? 'receipt' : 'issue';
            $this->recordStockMove(
                $source,
                $movementType,
                $quantity,
                $cost,
                $data['reason'],
                $actor,
                $date,
                $data['notes'] ?? null,
                $type === 'add' ? null : (int) $source->branch_id,
                $type === 'add' ? (int) $source->branch_id : null,
            );
            $source->{$type === 'add' ? 'increment' : 'decrement'}('quantity_on_hand', $quantity);

            return $this->stockData($source->fresh(['branch:id,name', 'stockCategory:id,name']));
        });
    }

    /** Register a fixed asset and write its initial location into the asset ledger. */
    public function createAsset(array $data, User $actor): array
    {
        $branch = $this->assertBranch((int) $data['branch_id']);
        $category = AssetCategory::query()->findOrFail($data['asset_category_id']);
        if ((int) $category->institute_id !== (int) $branch->institute_id) throw ValidationException::withMessages(['asset_category_id' => 'Choose a category from this institute.']);
        $this->assertRoom($data['room_id'] ?? null, (int) $branch->id);

        return DB::transaction(function () use ($data, $actor, $branch): array {
            $asset = Asset::query()->create($data);
            AssetMovement::query()->create([
                'asset_id' => $asset->id, 'movement_type' => 'registered', 'destination_branch_id' => $branch->id,
                'destination_room_id' => $data['room_id'] ?? null, 'recorded_by' => $actor->id,
                'reason' => 'Asset registered', 'movement_date' => now(), 'notes' => $data['notes'] ?? null,
                'transaction_key' => (string) Str::uuid(),
            ]);

            return $this->assetData($asset->fresh(['branch:id,name', 'room:id,name', 'assetCategory:id,name']));
        });
    }

    /** Move an asset between institute branches or retire it without deleting its history. */
    public function moveAsset(Asset $asset, array $data, User $actor): array
    {
        $this->assertAsset($asset);

        return DB::transaction(function () use ($asset, $data, $actor): array {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $fromBranch = (int) $asset->branch_id;
            $fromRoom = $asset->room_id === null ? null : (int) $asset->room_id;
            $type = $data['movement_type'];
            $toBranch = $type === 'transfer' ? $this->assertBranch((int) $data['destination_branch_id']) : null;
            if ($toBranch && (int) $toBranch->id === $fromBranch) throw ValidationException::withMessages(['destination_branch_id' => 'Choose a different branch for transfer.']);
            $toRoomId = $type === 'transfer' ? ($data['destination_room_id'] ?? null) : null;
            if ($toBranch) $this->assertRoom($toRoomId, (int) $toBranch->id);

            AssetMovement::query()->create([
                'asset_id' => $asset->id, 'movement_type' => $type, 'source_branch_id' => $fromBranch,
                'destination_branch_id' => $toBranch?->id, 'source_room_id' => $fromRoom,
                'destination_room_id' => $toRoomId, 'recorded_by' => $actor->id, 'reason' => $data['reason'],
                'movement_date' => $data['movement_date'] ?? now(), 'notes' => $data['notes'] ?? null,
                'transaction_key' => (string) Str::uuid(),
            ]);
            if ($type === 'transfer') $asset->update(['branch_id' => $toBranch->id, 'room_id' => $toRoomId]);
            else $asset->update(['status' => 'retired']);

            return $this->assetData($asset->fresh(['branch:id,name', 'room:id,name', 'assetCategory:id,name']));
        });
    }

    private function recordStockMove(Stock $stock, string $type, float $quantity, float $cost, string $reason, User $actor, mixed $date, ?string $notes, ?int $sourceBranch, ?int $destinationBranch, ?string $transactionKey = null): StockMovement
    {
        return StockMovement::query()->create([
            'stock_id' => $stock->id, 'movement_type' => $type, 'quantity' => $quantity,
            'unit_cost' => $cost, 'reason' => $reason, 'movement_date' => $date, 'notes' => $notes,
            'source_branch_id' => $sourceBranch, 'destination_branch_id' => $destinationBranch,
            'recorded_by' => $actor->id, 'transaction_key' => $transactionKey ?? (string) Str::uuid(),
        ]);
    }

    private function assertBranch(int $branchId): Branch
    {
        return Branch::query()->where('institute_id', $this->instituteProfile->id() ?? 0)->findOrFail($branchId);
    }

    private function assertStock(Stock $stock): void
    {
        $this->assertBranch((int) $stock->branch_id);
        if (! $stock->is_active) throw ValidationException::withMessages(['stock' => 'This stock item is inactive.']);
    }

    private function assertAsset(Asset $asset): void
    {
        $this->assertBranch((int) $asset->branch_id);
        if ($asset->status === 'retired') throw ValidationException::withMessages(['asset' => 'This asset has already been retired.']);
    }

    private function assertRoom(?int $roomId, int $branchId): void
    {
        if ($roomId !== null && ! Room::query()->where('branch_id', $branchId)->whereKey($roomId)->exists()) {
            throw ValidationException::withMessages(['room_id' => 'Choose a room in the selected branch.']);
        }
    }

    private function stockData(Stock $stock): array
    {
        return ['id' => $stock->id, 'code' => $stock->item_code, 'name' => $stock->item_name, 'category_id' => $stock->stock_category_id,
            'category' => $stock->stockCategory?->name ?? 'Uncategorized', 'branch_id' => $stock->branch_id, 'branch' => $stock->branch?->name,
            'quantity' => (float) $stock->quantity_on_hand, 'unit' => $stock->unit, 'reorder_level' => (float) $stock->reorder_level,
            'low_stock' => (float) $stock->quantity_on_hand <= (float) $stock->reorder_level, 'is_active' => $stock->is_active];
    }

    private function assetData(Asset $asset): array
    {
        return ['id' => $asset->id, 'code' => $asset->asset_code, 'name' => $asset->name, 'category_id' => $asset->asset_category_id,
            'category' => $asset->assetCategory?->name, 'branch_id' => $asset->branch_id, 'branch' => $asset->branch?->name,
            'room_id' => $asset->room_id, 'room' => $asset->room?->name, 'quantity' => 1, 'unit' => $asset->unit,
            'status' => $asset->status, 'condition' => $asset->condition, 'purchase_cost' => $asset->purchase_cost,
            'purchase_date' => $asset->purchase_date?->toDateString(), 'warranty_expires_on' => $asset->warranty_expires_on?->toDateString()];
    }
}
