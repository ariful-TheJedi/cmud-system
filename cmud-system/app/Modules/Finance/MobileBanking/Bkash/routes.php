<?php

use App\Http\Middleware\RequireBillingBranch;
use App\Modules\Finance\MobileBanking\Bkash\BkashPaymentController;
use Illuminate\Support\Facades\Route;

// Verification is restricted to signed-in finance users with billing branch access.
Route::middleware(['web', 'auth', RequireBillingBranch::class, 'permission:finance.student_tuition_payments.create|finance.student_other_payments.create'])
    ->prefix('bkash')
    ->name('bkash.')
    ->controller(BkashPaymentController::class)
    ->group(function (): void {
        Route::post('/verify-transaction', 'verify')->name('verify-transaction');
    });
