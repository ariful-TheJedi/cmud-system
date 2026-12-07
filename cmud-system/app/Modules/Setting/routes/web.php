<?php

use App\Modules\Setting\Controllers\Profile\ProfileController;
use App\Modules\Setting\Controllers\Security\SecurityController;

use Illuminate\Auth\Middleware\RequirePassword;

use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    Route::redirect('settings', '/settings/institute');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::inertia('settings/user-control', 'settings/user-control/index')
        ->middleware(\App\Http\Middleware\RequireAccessAdministrator::class)
        ->name('settings.user-control');

    Route::inertia('settings/finance-control', 'settings/finance-control')
        ->middleware('page-access:finance,academic-finance')
        ->name('settings.finance-control');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        
        ->middleware(RequirePassword::class)
        
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'security/settings/appearance')->name('appearance.edit');
});


Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');

