<?php

use App\Modules\Academy\Controllers\Admissions\StudentAdmissionController;
use App\Modules\Academy\Controllers\Admissions\StudentAdmissionPageController;
use App\Modules\Academy\Controllers\Catalog\AcademyManagementPageController;
use App\Modules\Academy\Controllers\Enrollments\StudentEnrollmentController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

require app_path('Modules/Setting/routes/web.php');

// Public entry point stays reachable and sends visitors to the protected app home.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function (): void {
    require __DIR__.'/pages/dashboard.php';

    Route::inertia('/stuff', 'stuff')->name('stuff.index');

    Route::redirect('/academy', '/academy/students')->name('academy.index');

    // Academy pages.
    Route::get('/academy/students', fn () => Inertia::render('academy/students'))
        ->name('academy.students.index');

    Route::inertia('/academy/students/exam-control', 'academy/students/exam-control')
        ->name('academy.students.exam-control');

    Route::redirect('/academy/manage', '/academy/manage/courses')
        ->name('academy.manage');

    Route::prefix('academy/manage')->name('academy.manage.')->group(function () {
        Route::get('/courses', [AcademyManagementPageController::class, 'courses'])->name('courses');
        Route::get('/batches', [AcademyManagementPageController::class, 'batches'])->name('batches');
        Route::get('/subjects', [AcademyManagementPageController::class, 'subjects'])->name('subjects');
        Route::get('/teachers', [AcademyManagementPageController::class, 'teachers'])->name('teachers');
    });

    Route::inertia('/academy/certificates', 'academy/certificates')
        ->name('academy.certificates');

    Route::inertia('/academy/class-routine', 'academy/class-routine')
        ->name('academy.class-routine');

    // Student billing consumes the enrollment-scoped Finance API; institute billing has its own workspace.
    Route::redirect('/billings', '/billings/student-bill')->name('billings.index');
    Route::inertia('/billings/student-bill', 'billings/student-bill')->name('billings.student-bill');
    Route::inertia('/billings/institute-billing', 'billings/institute-billing')->name('billings.institute-billing');
    Route::inertia('/billings/institute-other-bill', 'billings/institute-other-bill')->name('billings.institute-other-bill');

    // Inventory has its own authenticated page while the module workflows are built out.
    Route::inertia('/inventory', 'inventory/index')->name('inventory.index');

    // Demo finance reports; API integration will follow.
    Route::redirect('/finance', '/finance/student-revenue')->name('finance.index');
    Route::inertia('/finance/student-revenue', 'finance/student-revenue')->name('finance.student-revenue');
    Route::inertia('/finance/institute-expenditure', 'finance/institute-expenditure')->name('finance.institute-expenditure');
    Route::inertia('/finance/academic-control', 'finance/academic-control')->name('finance.academic-control');
    Route::inertia('/finance/institute-billing-control', 'finance/institute-billing-control')->name('finance.institute-billing-control');

    Route::inertia('/settings/institute', 'settings/institute')
        ->name('settings.institute');

    Route::get('/settings/academy', [AcademyManagementPageController::class, 'settings'])
        ->name('settings.academy');


    Route::get('/academy/students/admission', [StudentAdmissionPageController::class, 'create'])
        ->name('academy.students.admission');

    Route::get('/academy/students/enrollment', [StudentAdmissionPageController::class, 'enroll'])
        ->name('academy.students.enrollment.create');

    Route::post('/academy/students/admissions', [StudentAdmissionController::class, 'store'])
        ->name('academy.students.admission.store');

    Route::post('/academy/students/{studentCode}/enrollments', [StudentEnrollmentController::class, 'store'])
        ->name('academy.students.enrollments.store');

    Route::fallback(fn () => Inertia::render('errors/404')
        ->toResponse(request())
        ->setStatusCode(404));
});
