<?php

use App\Modules\Finance\InstituteBillingControl\Controllers\InstituteBillingControlController;
use Illuminate\Support\Facades\Route;

// Keep institute billing catalog endpoints grouped with this feature's layers.
Route::prefix('institute-billing-control')->name('institute-billing-control.')->middleware(['web', 'auth'])->controller(InstituteBillingControlController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:finance.institute_billing_control.view')->name('index');
    Route::post('/categories', 'storeCategory')->middleware('permission:finance.institute_billing_categories.create')->name('categories.store');
    Route::post('/categories/{category}/items', 'storeItem')->middleware('permission:finance.institute_billing_items.create')->whereNumber('category')->name('items.store');
    Route::post('/items/{item}/prices', 'storePrice')->middleware('permission:finance.institute_billing_prices.create_version')->whereNumber('item')->name('prices.store');
});
