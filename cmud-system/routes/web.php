<?php

use App\Modules\Academy\Controllers\Admissions\StudentAdmissionController;
use App\Modules\Academy\Controllers\Admissions\StudentAdmissionPageController;
use App\Modules\Academy\Controllers\Catalog\AcademyManagementPageController;
use App\Modules\Academy\Controllers\Enrollments\StudentEnrollmentController;
use App\Modules\Academy\Controllers\Enrollments\EnrollmentManagementPageController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

require app_path('Modules/Setting/routes/web.php');

// Open the application at its dashboard by default.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function (): void {
    require __DIR__.'/pages/dashboard.php';

    // Isolated UI prototype; sample access changes never reach the database.
    Route::redirect('/experimental', '/settings/user-control');
    Route::redirect('/settings/experimental', '/settings/user-control');

    Route::inertia('/stuff', 'stuff')->middleware('page-access:institute,staff')->name('stuff.index');

    Route::redirect('/academy', '/academy/students')->name('academy.index');

    // Academy pages.
    Route::get('/academy/students', fn () => Inertia::render('academy/students'))
        ->middleware('page-access:academy,students')
        ->name('academy.students.index');

    Route::inertia('/academy/students/exam-control', 'academy/students/exam-control')
        ->middleware('page-access:academy,exams')
        ->name('academy.students.exam-control');

    Route::redirect('/academy/manage', '/academy/manage/courses')
        ->name('academy.manage');

    Route::prefix('academy/manage')->name('academy.manage.')->group(function () {
        Route::get('/enrollments', [EnrollmentManagementPageController::class, 'index'])->middleware('page-access:academy,enrollments')->name('enrollments');
        Route::get('/courses', [AcademyManagementPageController::class, 'courses'])->middleware('page-access:academy,courses')->name('courses');
        Route::get('/batches', [AcademyManagementPageController::class, 'batches'])->middleware('page-access:academy,batches')->name('batches');
        Route::get('/subjects', [AcademyManagementPageController::class, 'subjects'])->middleware('page-access:academy,subjects')->name('subjects');
        Route::get('/teachers', [AcademyManagementPageController::class, 'teachers'])->middleware('page-access:academy,teachers')->name('teachers');
    });

    Route::inertia('/academy/certificates', 'academy/certificates')
        ->middleware('page-access:academy,certificates')
        ->name('academy.certificates');

    Route::redirect('/academy/class-routine', '/academy/class-routine/archive')
        ->middleware('page-access:academy,routine')
        ->name('academy.class-routine');

    Route::inertia('/academy/class-routine/editor', 'academy/class-routine')
        ->middleware('page-access:academy,routine')
        ->name('academy.class-routine.editor');

    Route::redirect('/academy/class-routine/published', '/academy/class-routine/archive')
        ->middleware('page-access:academy,routine')
        ->name('academy.class-routine.published');

    Route::inertia('/academy/class-routine/archive', 'academy/class-routine-archive')
        ->middleware('page-access:academy,routine')
        ->name('academy.class-routine.archive');

    // Student billing consumes the enrollment-scoped Finance API; institute billing has its own workspace.
    Route::redirect('/billings', '/billings/student-bill')->name('billings.index');
    Route::inertia('/billings/student-bill', 'billings/student-bill')->middleware('page-access:finance,student-payments')->name('billings.student-bill');
    Route::inertia('/billings/institute-billing', 'billings/institute-billing')->middleware('page-access:finance,institute-bills')->name('billings.institute-billing');
    Route::inertia('/billings/institute-other-bill', 'billings/institute-other-bill')->middleware('page-access:finance,other-income')->name('billings.institute-other-bill');

    // Inventory has its own authenticated page while the module workflows are built out.
    Route::inertia('/inventory', 'inventory/index')->middleware('page-access:institute,inventory')->name('inventory.index');
    Route::inertia('/institute/class-rooms', 'institute/class-rooms')->middleware('page-access:institute,class-rooms')->name('institute.class-rooms');

    // Finance report pages load their branch-scoped data from the Report API module.
    Route::redirect('/finance', '/report')->name('finance.index');
    Route::redirect('/finance/income-vs-expense', '/report/income-vs-expense');
    Route::redirect('/student-revenue', '/report/student-revenue');
    Route::redirect('/finance/student-revenue', '/report/student-revenue');
    Route::redirect('/finance/student-transactions', '/report/student-revenue-report');
    Route::redirect('/student-revenue/transactions', '/report/student-revenue-report');
    Route::redirect('/student-revenue-report', '/report/student-revenue-report');
    Route::redirect('/finance/institute-expenditure', '/report/institute-expenditure');
    Route::redirect('/finance/institute-expenditure-report', '/report/institute-expenditure-report');
    Route::redirect('/institute-expenditure-report', '/report/institute-expenditure-report');
    Route::redirect('/report', '/report/student-revenue')->name('report.index');
    Route::inertia('/report/income-vs-expense', 'finance/income-vs-expense')->middleware('page-access:finance,income-vs-expense')->name('report.income-vs-expense');
    Route::inertia('/report/student-revenue', 'finance/student-revenue')->middleware('page-access:finance,revenue')->name('report.student-revenue');
    Route::inertia('/report/student-revenue-report', 'finance/student-transactions')->middleware('page-access:finance,student-transactions')->name('report.student-revenue.transactions');
    Route::inertia('/report/institute-expenditure', 'finance/institute-expenditure')->middleware('page-access:finance,expenditure')->name('report.institute-expenditure');
    Route::inertia('/report/institute-expenditure-report', 'finance/institute-expenditure-transactions')->middleware('page-access:finance,expenditure')->name('report.institute-expenditure.transactions');
    Route::inertia('/finance/academic-control', 'finance/academic-control')->middleware('page-access:finance,academic-finance')->name('finance.academic-control');
    Route::inertia('/finance/institute-billing-control', 'finance/institute-billing-control')->middleware('page-access:finance,billing-control')->name('finance.institute-billing-control');

    Route::inertia('/settings/institute', 'settings/institute')
        ->middleware('page-access:institute,settings')
        ->name('settings.institute');

    Route::get('/settings/academy', [AcademyManagementPageController::class, 'settings'])
        ->middleware('page-access:academy,courses')
        ->name('settings.academy');


    Route::get('/academy/students/admission', [StudentAdmissionPageController::class, 'create'])
        ->middleware('page-access:academy,admission')
        ->name('academy.students.admission');

    Route::get('/academy/students/enrollment', [StudentAdmissionPageController::class, 'enroll'])
        ->middleware('permission:academy.enrollments.create')
        ->name('academy.students.enrollment.create');

    Route::post('/academy/students/admissions', [StudentAdmissionController::class, 'store'])
        ->middleware('permission:academy.students.admit')
        ->name('academy.students.admission.store');

    Route::post('/academy/students/{studentCode}/enrollments', [StudentEnrollmentController::class, 'store'])
        ->middleware('permission:academy.enrollments.create')
        ->name('academy.students.enrollments.store');

    Route::fallback(fn () => Inertia::render('errors/404')
        ->toResponse(request())
        ->setStatusCode(404));
});
