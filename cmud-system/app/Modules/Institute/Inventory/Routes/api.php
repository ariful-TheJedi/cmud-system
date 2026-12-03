<?php

use App\Modules\Institute\Inventory\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;

// Keep inventory endpoints beside their requests, controller, and business service.
Route::prefix('inventory')->name('inventory.')->middleware(['web', 'auth'])->controller(InventoryController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/options', 'options')->name('options');
    Route::post('/stocks', 'storeStock')->name('stocks.store');
    Route::post('/stocks/{stock}/movements', 'moveStock')->whereNumber('stock')->name('stocks.movements.store');
    Route::post('/assets', 'storeAsset')->name('assets.store');
    Route::post('/assets/{asset}/movements', 'moveAsset')->whereNumber('asset')->name('assets.movements.store');
});
