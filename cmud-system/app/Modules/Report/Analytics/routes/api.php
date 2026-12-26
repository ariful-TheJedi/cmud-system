<?php

use App\Modules\Report\Analytics\Controllers\AdmissionAnalyticsController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports/analytics')->name('reports.analytics.')
    ->middleware(['web', 'auth'])
    ->group(function (): void {
        Route::get('/admissions', AdmissionAnalyticsController::class)
            ->middleware('permission:dashboard.admission_analytics.view')
            ->name('admissions');
    });
