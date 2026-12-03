<?php

use App\Modules\Finance\InstituteBillingControl\Controllers\InstituteBillingControlController;
use Illuminate\Support\Facades\Route;

// Keep institute billing catalog endpoints grouped with this feature's layers.
Route::prefix('institute-billing-control')->name('institute-billing-control.')->middleware(['web', 'auth'])->controller(InstituteBillingControlController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/categories', 'storeCategory')->name('categories.store');
    Route::post('/categories/{category}/items', 'storeItem')->whereNumber('category')->name('items.store');
    Route::post('/items/{item}/prices', 'storePrice')->whereNumber('item')->name('prices.store');
});
