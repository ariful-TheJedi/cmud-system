<?php

use App\Modules\Institute\Controllers\Institute\InstituteController;
use App\Modules\Institute\Controllers\Stuff\StuffController;
use Illuminate\Support\Facades\Route;

// Institute settings and staff APIs use the signed-in web session and database permission grants.
Route::middleware(['web', 'auth'])->group(function (): void {

Route::prefix('settings/institutes')->name('settings.institutes.')->controller(InstituteController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:institute.settings.view')->name('index');
    Route::get('{institute}', 'show')->middleware('permission:institute.settings.view')->name('show');
    Route::put('{institute}', 'update')->middleware('permission:institute.settings.update')->name('update');
});

// Stuff directory and profile routes delegate validation and persistence to module classes.
Route::prefix('stuff')->name('stuff.')->controller(StuffController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:institute.staff.view')->name('index');
    Route::get('/options', 'options')->middleware('permission:institute.staff.view')->name('options');
    Route::post('/', 'store')->middleware('permission:institute.staff.create')->name('store');
    Route::get('{stuff}/nid/download', 'downloadNid')->middleware('permission:institute.staff.download_nid')->name('nid.download');
    Route::get('{stuff}', 'show')->middleware('permission:institute.staff.view')->name('show');
    Route::put('{stuff}', 'update')->middleware('permission:institute.staff.update')->name('update');
});

});

require __DIR__.'/../Inventory/Routes/api.php';
require __DIR__.'/../ClassRoom/Routes/api.php';
