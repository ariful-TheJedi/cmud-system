<?php

use App\Models\Institute\Asset;
use App\Models\Institute\AssetCategory;
use App\Models\Institute\AssetMovement;
use App\Models\Institute\Branch;
use App\Models\Institute\Institute;
use App\Models\Institute\Stock;
use App\Models\Institute\StockCategory;
use App\Models\Institute\StockMovement;
use App\Models\Security\Permission;
use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Create an institute, two branches, inventory categories, and an operator. */
function inventoryApiFixture(): array
{
    $institute = Institute::query()->create([
        'code' => 'INV-'.fake()->unique()->numerify('####'), 'name' => 'Inventory Test Institute',
        'phone' => '01710000001', 'email' => fake()->unique()->safeEmail(), 'address' => 'Test institute', 'is_active' => true,
    ]);
    $branches = collect(['North', 'South'])->map(fn (string $name, int $index) => Branch::query()->create([
        'institute_id' => $institute->id, 'code' => 'INV-B'.$index.'-'.fake()->unique()->numerify('###'),
        'name' => $name.' Inventory Branch', 'phone' => '0171000000'.($index + 2), 'address' => 'Branch '.$name, 'is_active' => true,
    ]));
    $stockCategory = StockCategory::query()->create(['name' => 'Inventory Test Supplies', 'description' => 'Test category', 'is_active' => true]);
    $assetCategory = AssetCategory::query()->create([
        'institute_id' => $institute->id, 'code' => 'INV-CAT', 'name' => 'Inventory Test Equipment', 'is_active' => true,
    ]);
    $user = User::query()->create([
        'name' => 'Inventory Operator', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'is_active' => true,
        'branch_id' => $branches[0]->id,
    ]);
    $user->branches()->sync($branches->pluck('id')->all());
    $permissionIds = Permission::query()
        ->where('guard_name', 'web')
        ->whereIn('name', [
            'institute.inventory.view',
            'institute.inventory.stocks.create',
            'institute.inventory.stocks.move',
            'institute.inventory.assets.create',
            'institute.inventory.assets.move',
        ])
        ->pluck('id');
    $user->permissions()->sync($permissionIds);

    return compact('institute', 'branches', 'stockCategory', 'assetCategory', 'user');
}

it('creates stock and records add and removal operations while rejecting negative availability', function (): void {
    $fixture = inventoryApiFixture();
    $this->actingAs($fixture['user'])->postJson('/api/v1/inventory/stocks', [
        'branch_id' => $fixture['branches'][0]->id, 'stock_category_id' => $fixture['stockCategory']->id,
        'item_code' => 'GLOVE-01', 'item_name' => 'Examination gloves', 'unit' => 'boxes', 'starting_quantity' => 10,
        'reorder_level' => 2, 'unit_cost' => 120,
    ])->assertCreated()->assertJsonPath('data.quantity', 10);
    $stock = Stock::query()->firstOrFail();

    $this->actingAs($fixture['user'])->postJson('/api/v1/inventory/stocks/'.$stock->id.'/movements', [
        'movement_type' => 'add', 'quantity' => 5, 'reason' => 'Restock',
    ])->assertCreated()->assertJsonPath('data.quantity', 15);
    $this->actingAs($fixture['user'])->postJson('/api/v1/inventory/stocks/'.$stock->id.'/movements', [
        'movement_type' => 'remove', 'quantity' => 3, 'reason' => 'Practical class',
    ])->assertCreated()->assertJsonPath('data.quantity', 12);
    $this->actingAs($fixture['user'])->postJson('/api/v1/inventory/stocks/'.$stock->id.'/movements', [
        'movement_type' => 'remove', 'quantity' => 99, 'reason' => 'Invalid issue',
    ])->assertUnprocessable()->assertJsonValidationErrors('quantity');

    expect((float) $stock->fresh()->quantity_on_hand)->toBe(12.0)
        ->and(StockMovement::query()->count())->toBe(3);
});

it('shows legacy movements in their stock branch history when endpoint branch IDs are absent', function (): void {
    $fixture = inventoryApiFixture();
    $stock = Stock::query()->create([
        'branch_id' => $fixture['branches'][0]->id,
        'stock_category_id' => $fixture['stockCategory']->id,
        'item_code' => 'LEGACY-01',
        'item_name' => 'Legacy branch stock',
        'unit' => 'boxes',
        'quantity_on_hand' => 4,
        'reorder_level' => 1,
        'is_active' => true,
    ]);
    StockMovement::query()->create([
        'stock_id' => $stock->id,
        'movement_type' => 'opening_balance',
        'quantity' => 4,
        'unit_cost' => 10,
        'reason' => 'Imported opening balance',
        'movement_date' => now(),
        // Legacy rows predate the source and destination branch tracking columns.
        'source_branch_id' => null,
        'destination_branch_id' => null,
        'recorded_by' => $fixture['user']->id,
        'transaction_key' => (string) Str::uuid(),
    ]);

    $this->actingAs($fixture['user'])
        ->getJson('/api/v1/inventory?branch_id='.$fixture['branches'][0]->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.movements')
        ->assertJsonPath('data.movements.0.item_code', 'LEGACY-01');
});

it('transfers stock between branches and returns the updated destination balance', function (): void {
    $fixture = inventoryApiFixture();
    $stock = Stock::query()->create([
        'branch_id' => $fixture['branches'][0]->id, 'stock_category_id' => $fixture['stockCategory']->id,
        'item_code' => 'MASK-01', 'item_name' => 'Surgical masks', 'unit' => 'boxes', 'quantity_on_hand' => 8,
        'reorder_level' => 1, 'is_active' => true,
    ]);

    $this->actingAs($fixture['user'])->postJson('/api/v1/inventory/stocks/'.$stock->id.'/movements', [
        'movement_type' => 'transfer', 'quantity' => 3, 'destination_branch_id' => $fixture['branches'][1]->id,
        'reason' => 'Branch allocation',
    ])->assertCreated()->assertJsonPath('data.source.quantity', 5)->assertJsonPath('data.destination.quantity', 3);

    expect((float) $stock->fresh()->quantity_on_hand)->toBe(5.0)
        ->and((float) Stock::query()->where('branch_id', $fixture['branches'][1]->id)->firstOrFail()->quantity_on_hand)->toBe(3.0);
});

it('registers and transfers an asset while preserving its movement history', function (): void {
    $fixture = inventoryApiFixture();
    $created = $this->actingAs($fixture['user'])->postJson('/api/v1/inventory/assets', [
        'asset_category_id' => $fixture['assetCategory']->id, 'branch_id' => $fixture['branches'][0]->id,
        'asset_code' => 'PROJECTOR-01', 'name' => 'Classroom projector', 'purchase_cost' => 45000,
        'unit' => 'unit', 'condition' => 'good', 'status' => 'active',
    ])->assertCreated()->assertJsonPath('data.name', 'Classroom projector');
    $assetId = $created->json('data.id');

    $this->actingAs($fixture['user'])->postJson('/api/v1/inventory/assets/'.$assetId.'/movements', [
        'movement_type' => 'transfer', 'destination_branch_id' => $fixture['branches'][1]->id,
        'reason' => 'Room reassignment',
    ])->assertCreated()->assertJsonPath('data.branch_id', $fixture['branches'][1]->id);

    expect(Asset::query()->findOrFail($assetId)->branch_id)->toBe($fixture['branches'][1]->id)
        ->and(AssetMovement::query()->where('asset_id', $assetId)->count())->toBe(2);
});
