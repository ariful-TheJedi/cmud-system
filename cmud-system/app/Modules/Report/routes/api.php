<?php

use App\Http\Middleware\RequireBillingBranch;
use App\Modules\Report\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')
    ->middleware(['web', 'auth', RequireBillingBranch::class])
    ->group(function (): void {
        Route::get('/student-revenue', [ReportController::class, 'studentRevenue'])
            ->middleware('permission:finance.revenue.view')
            ->name('student-revenue');
        Route::get('/student-revenue-transactions', [ReportController::class, 'studentRevenueTransactions'])
            ->middleware('permission:finance.student_payments.view|finance.revenue.view')
            ->name('student-revenue.transactions');
        Route::get('/institute-expenditure', [ReportController::class, 'instituteExpenditure'])
            ->middleware('permission:finance.expenditure.view')
            ->name('institute-expenditure');
        Route::get('/institute-expenditure-transactions', [ReportController::class, 'instituteExpenditureTransactions'])
            ->middleware('permission:finance.expenditure.view|finance.institute_bills.view')
            ->name('institute-expenditure.transactions');
        Route::get('/income-vs-expense', [ReportController::class, 'incomeVsExpense'])
            ->middleware(['permission:finance.revenue.view', 'permission:finance.expenditure.view'])
            ->name('income-vs-expense');
    });

require app_path('Modules/Report/Analytics/routes/api.php');

