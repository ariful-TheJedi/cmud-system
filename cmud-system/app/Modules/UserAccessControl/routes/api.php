<?php

use App\Http\Middleware\RequireAccessAdministrator;
use App\Http\Middleware\RequireUserAccessSchema;
use App\Modules\UserAccessControl\Controllers\UserAccessControl\UserAccessController;
use App\Modules\UserAccessControl\Controllers\UserAccessControl\UserManagementController;
use Illuminate\Support\Facades\Route;

// These endpoints use the signed-in web session so browser requests retain CSRF protection.
// Every route is restricted to active super admins and requires the user-access schema.
Route::prefix('users')
    ->name('users.')
    ->middleware(['web', 'auth', RequireAccessAdministrator::class, RequireUserAccessSchema::class])
    ->group(function (): void {
        // Search and filter the managed-user directory; account creation starts without access grants.
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::post('/', [UserManagementController::class, 'store'])->middleware('throttle:10,1')->name('store');

        // Reference data used by the access editor, including configured permissions and branches.
        Route::get('access-catalog', [UserAccessController::class, 'catalog'])->name('access-catalog');
        Route::get('branches', [UserAccessController::class, 'branches'])->name('branches');

        // Allow an existing staff record with an email address to be provisioned as a user account.
        Route::get('eligible-employees', [UserManagementController::class, 'eligibleEmployees'])->name('eligible-employees');
        Route::post('from-employee', [UserManagementController::class, 'storeFromEmployee'])->middleware('throttle:10,1')->name('store-from-employee');

        // Read and update one user's designation, branch scope, and managed permission grants.
        Route::get('{user}/access', [UserAccessController::class, 'show'])->whereNumber('user')->name('access.show');
        Route::put('{user}/access', [UserAccessController::class, 'update'])->whereNumber('user')->name('access.update');
        Route::put('{user}/password', [UserAccessController::class, 'resetPassword'])->whereNumber('user')->middleware('throttle:10,1')->name('password.reset');

        // Return the paginated audit history for a user's access changes.
        Route::get('{user}/access-history', [UserAccessController::class, 'history'])->whereNumber('user')->name('access-history');
    });
