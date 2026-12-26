<?php

use App\Modules\Finance\Controllers\InstituteBill\InstituteBillController;
use App\Modules\Finance\Controllers\InstituteOtherBill\InstituteOtherBillController;
use App\Modules\Finance\Controllers\CourseFeeControlController;
use App\Modules\Finance\Controllers\StudentPaymentController;
use App\Modules\Finance\Controllers\StudentExpenseControlController;
use App\Modules\Finance\Controllers\FinancialAccountController;
use App\Http\Middleware\RequireBillingBranch;
use Illuminate\Support\Facades\Route;

require __DIR__.'/../InstituteBillingControl/Routes/api.php';
require __DIR__.'/../MobileBanking/Bkash/routes.php';

// Account details have their own endpoints; transfer workflows remain separate for future use.
Route::prefix('financial-accounts')->name('financial-accounts.')->middleware(['web', 'auth'])
    ->controller(FinancialAccountController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{financialAccount}', 'update')->whereNumber('financialAccount')->name('update');
        Route::delete('/{financialAccount}', 'destroy')->whereNumber('financialAccount')->name('destroy');
    });

// Academic fee changes use the authenticated session user for approval history.
Route::prefix('academic-fees')->name('academic-fees.')->middleware(['web', 'auth'])->group(function (): void {
    // This is a JSON lookup; avoid page-branding schema queries while retaining session auth.
    Route::get('/courses', [CourseFeeControlController::class, 'index'])
        ->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class)->name('courses.index');
    Route::put('/courses/{course}/fee', [CourseFeeControlController::class, 'update'])->name('courses.fee.update');
});

// Shared student expense setup uses the same authenticated session as academic fee control.
Route::prefix('academic-expenses')->name('academic-expenses.')->middleware(['web', 'auth'])
    ->controller(StudentExpenseControlController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{expenseType}', 'update')->whereNumber('expenseType')->name('update');
        Route::post('/{expenseType}/prices', 'storePrice')->whereNumber('expenseType')->name('prices.store');
        Route::put('/{expenseType}/prices/{price}', 'updatePrice')->whereNumber('expenseType')->whereNumber('price')->name('prices.update');
        Route::post('/{expenseType}/prices/{price}/approve', 'approvePrice')->whereNumber('expenseType')->whereNumber('price')->name('prices.approve');
    });

// Student receipts remain session-authenticated and branch-scoped at the route and query layers.
Route::middleware(['web', 'auth', RequireBillingBranch::class])->group(function (): void {
    Route::get('/student-payments', [StudentPaymentController::class, 'index'])->name('student-payments.register');
    Route::get('/student-revenue-report', [StudentPaymentController::class, 'revenueReport'])
        ->middleware('permission:finance.student_payments.view|finance.revenue.view')->name('student-payments.revenue-report');
    Route::post('/student-payments/tuition', [StudentPaymentController::class, 'storeTuition'])
        ->middleware(['permission:finance.student_tuition_payments.create', 'throttle:student-payment-submissions'])->name('student-payments.tuition.store');
    Route::post('/student-payments/other-expenses', [StudentPaymentController::class, 'storeOtherExpense'])
        ->middleware(['permission:finance.student_other_payments.create', 'throttle:student-payment-submissions'])->name('student-payments.other-expenses.store');
});

Route::prefix('institute-bills')->name('institute-bills.')->middleware(['web', 'auth', RequireBillingBranch::class])->group(function (): void {
    Route::get('/options', [InstituteBillController::class, 'options'])->middleware('permission:finance.institute_bills.create')->name('options');
    Route::get('/billing-items', [InstituteBillController::class, 'billingItems'])->middleware('permission:finance.institute_bills.create')->name('billing-items');
    Route::get('/', [InstituteBillController::class, 'index'])->middleware('permission:finance.institute_bills.view|finance.expenditure.view')->name('index');
    // Bill creation runs through web session auth so the recorder always comes from the signed-in user.
    Route::post('/', [InstituteBillController::class, 'store'])->middleware('permission:finance.institute_bills.create')->name('store');
    Route::post('/{bill}/payments', [InstituteBillController::class, 'storeCashPayment'])
        ->middleware('permission:finance.institute_bill_payments.create')
        ->whereNumber('bill')
        ->name('payments.store');
    Route::get('/{bill}', [InstituteBillController::class, 'show'])->middleware('permission:finance.institute_bills.view')->whereNumber('bill')->name('show');
    // Status changes use the authenticated session user for approval audit fields.
    Route::patch('/{bill}/status', [InstituteBillController::class, 'updateStatus'])
        ->middleware('permission:finance.institute_bills.update_status')
        ->whereNumber('bill')
        ->name('status.update');
});

Route::prefix('institute-other-bills')->name('institute-other-bills.')
    ->middleware(['web', 'auth', RequireBillingBranch::class])->group(function (): void {
        Route::get('/options', [InstituteOtherBillController::class, 'options'])->name('options');
        Route::get('/', [InstituteOtherBillController::class, 'index'])->name('index');
        Route::post('/', [InstituteOtherBillController::class, 'store'])->name('store');
        Route::get('/{bill}', [InstituteOtherBillController::class, 'show'])->whereNumber('bill')->name('show');
        Route::put('/{bill}', [InstituteOtherBillController::class, 'update'])->whereNumber('bill')->name('update');
        Route::delete('/{bill}', [InstituteOtherBillController::class, 'destroy'])->whereNumber('bill')->name('destroy');
    });
