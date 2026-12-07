<?php

use App\Modules\Institute\Inventory\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;

// Keep inventory endpoints beside their requests, controller, and business service.
Route::prefix('inventory')->name('inventory.')->middleware(['web', 'auth'])->controller(InventoryController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:institute.inventory.view')->name('index');
    Route::get('/options', 'options')->middleware('permission:institute.inventory.view')->name('options');
    Route::post('/stocks', 'storeStock')->middleware('permission:institute.inventory.stocks.create')->name('stocks.store');
    Route::post('/stocks/{stock}/movements', 'moveStock')->middleware('permission:institute.inventory.stocks.move')->whereNumber('stock')->name('stocks.movements.store');
    Route::post('/assets', 'storeAsset')->middleware('permission:institute.inventory.assets.create')->name('assets.store');
    Route::post('/assets/{asset}/movements', 'moveAsset')->middleware('permission:institute.inventory.assets.move')->whereNumber('asset')->name('assets.movements.store');
});
