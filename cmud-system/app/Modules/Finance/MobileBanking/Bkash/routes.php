<?php

use App\Http\Middleware\RequireBillingBranch;
use App\Modules\Finance\MobileBanking\Bkash\BkashPaymentController;
use Illuminate\Support\Facades\Route;

// Verification is restricted to signed-in finance users or enrollment staff, with billing branch access.
Route::post('bkash/verify-transaction', [BkashPaymentController::class, 'verify'])
    ->middleware([
        'web',
        'auth',
        'throttle:bkash-verification',
        RequireBillingBranch::class,
        'permission:finance.student_tuition_payments.create|finance.student_other_payments.create|academy.enrollments.create',
    ])
    ->name('bkash.verify-transaction');
