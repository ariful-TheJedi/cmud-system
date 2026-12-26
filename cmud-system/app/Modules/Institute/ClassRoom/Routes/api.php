<?php

use App\Modules\Institute\ClassRoom\Controllers\ClassRoomController;
use Illuminate\Support\Facades\Route;

// Class room CRUD stays separate from inventory while sharing the existing rooms table.
Route::prefix('class-rooms')->name('class-rooms.')->middleware(['web', 'auth'])->controller(ClassRoomController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:institute.class_rooms.view')->name('index');
    Route::get('/options', 'options')->middleware('permission:institute.class_rooms.view')->name('options');
    Route::post('/', 'store')->middleware('permission:institute.class_rooms.create')->name('store');
    Route::get('/{classRoom}', 'show')->whereNumber('classRoom')->middleware('permission:institute.class_rooms.view')->name('show');
    Route::put('/{classRoom}', 'update')->whereNumber('classRoom')->middleware('permission:institute.class_rooms.update')->name('update');
    Route::delete('/{classRoom}', 'destroy')->whereNumber('classRoom')->middleware('permission:institute.class_rooms.delete')->name('destroy');
});
