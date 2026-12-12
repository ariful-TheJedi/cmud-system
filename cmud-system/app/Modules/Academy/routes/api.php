<?php

use App\Modules\Academy\Controllers\AcademicProgress\AcademicProgressController;
use App\Modules\Academy\Controllers\AcademicProgress\StudentAcademicOverviewController;
use App\Modules\Academy\Controllers\Admissions\StudentAdmissionController;
use App\Modules\Academy\Controllers\Catalog\AcademyCatalogController;
use App\Modules\Academy\Controllers\Certificates\CertificateOverviewController;
use App\Modules\Academy\Controllers\Certificates\CertificateManagementController;
use App\Modules\Academy\Controllers\ClassRoutine\ClassRoutineController;
use App\Modules\Academy\Controllers\Communications\StudentCommunicationController;
use App\Modules\Academy\Controllers\Communications\StudentNotificationController;
use App\Modules\Academy\Controllers\Dashboard\DashboardOverviewController;
use App\Modules\Academy\Controllers\Enrollments\EnrollmentController;
use App\Modules\Academy\Controllers\Enrollments\StudentEnrollmentController;
use App\Modules\Academy\Controllers\Students\StudentController;
use App\Modules\Academy\Requests\StudentSearchRequest;
use App\Modules\Academy\Controllers\Students\StudentUpdateController;
use App\Modules\Academy\Controllers\Teachers\TeacherManagementController;
use App\Modules\Finance\Controllers\StudentFinancialOverviewController;
use App\Modules\Finance\Controllers\StudentPaymentHistoryController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/ExamControl.php';
require __DIR__.'/CertificateControl.php';

/*
 * The root API route file loads this module beneath /api/v1. Keep URL and
 * controller mappings here; validation and workflow rules belong in requests
 * and services.
 */

// Every Academy API request uses the signed-in web session; action grants are enforced per route.
Route::middleware(['web', 'auth'])->group(function (): void {

// Weekly routines are persisted per institute; their class sessions live in the entries JSON column.
Route::prefix('class-routines')->name('class-routines.')->controller(ClassRoutineController::class)->group(function (): void {
    Route::get('', 'index')->name('index');
    Route::post('', 'store')->name('store');
    Route::get('{classRoutine}', 'show')->whereNumber('classRoutine')->name('show');
    Route::put('{classRoutine}', 'update')->whereNumber('classRoutine')->name('update');
    Route::delete('{classRoutine}', 'destroy')->whereNumber('classRoutine')->name('destroy');
});

Route::get('dashboard/overview', DashboardOverviewController::class)
    ->middleware('permission:dashboard.view')->name('dashboard.overview');

// Manage course structures and the groups, subjects, and teachers that use them.
Route::prefix('academy-catalog')->name('academy.catalog.')->controller(AcademyCatalogController::class)->group(function (): void {
    // Courses own the stages used to track enrollment progress.
    Route::get('courses', 'courses')->middleware('permission:academy.courses.view')->name('courses.index');
    Route::post('courses', 'storeCourse')->middleware('permission:academy.courses.create')->name('courses.store');
    Route::get('courses/{course}', 'showCourse')->middleware('permission:academy.courses.view')->name('courses.show');
    Route::put('courses/{course}', 'updateCourse')->middleware('permission:academy.courses.update')->name('courses.update');
    Route::delete('courses/{course}', 'destroyCourse')->middleware('permission:academy.courses.delete')->name('courses.destroy');
    Route::get('courses/{course}/stages', 'stages')->middleware('permission:academy.course_stages.view')->name('courses.stages.index');
    Route::post('courses/{course}/stages', 'storeStage')->middleware('permission:academy.course_stages.create')->name('courses.stages.store');
    Route::get('courses/{course}/stages/{stage}', 'showStage')->middleware('permission:academy.course_stages.view')->name('courses.stages.show');
    Route::put('courses/{course}/stages/{stage}', 'updateStage')->middleware('permission:academy.course_stages.update')->name('courses.stages.update');
    Route::delete('courses/{course}/stages/{stage}', 'destroyStage')->middleware('permission:academy.course_stages.delete')->name('courses.stages.destroy');

    // Batches assign a course offering to a particular branch and schedule.
    Route::get('batches', 'batches')->middleware('permission:academy.batches.view')->name('batches.index');
    Route::post('batches', 'storeBatch')->middleware('permission:academy.batches.create')->name('batches.store');
    Route::get('batches/{batch}', 'showBatch')->middleware('permission:academy.batches.view')->name('batches.show');
    Route::put('batches/{batch}', 'updateBatch')->middleware('permission:academy.batches.update')->name('batches.update');
    Route::delete('batches/{batch}', 'destroyBatch')->middleware('permission:academy.batches.delete')->name('batches.destroy');

    // Subjects and teachers are maintained independently from enrollment records.
    Route::get('subjects', 'subjects')->middleware('permission:academy.subjects.view')->name('subjects.index');
    Route::post('subjects', 'storeSubject')->middleware('permission:academy.subjects.create')->name('subjects.store');
    Route::get('subjects/{subject}', 'showSubject')->middleware('permission:academy.subjects.view')->name('subjects.show');
    Route::put('subjects/{subject}', 'updateSubject')->middleware('permission:academy.subjects.update')->name('subjects.update');
    Route::delete('subjects/{subject}', 'destroySubject')->middleware('permission:academy.subjects.delete')->name('subjects.destroy');

    Route::get('teachers', [TeacherManagementController::class, 'index'])->middleware('permission:academy.teachers.view')->name('teachers.index');
    Route::post('teachers', [TeacherManagementController::class, 'store'])->middleware('permission:academy.teachers.create')->name('teachers.store');
    Route::get('teachers/{teacher}', [TeacherManagementController::class, 'show'])->middleware('permission:academy.teachers.view')->name('teachers.show');
    Route::put('teachers/{teacher}', [TeacherManagementController::class, 'update'])->middleware('permission:academy.teachers.update')->name('teachers.update');
    Route::delete('teachers/{teacher}', [TeacherManagementController::class, 'destroy'])->middleware('permission:academy.teachers.delete')->name('teachers.destroy');
});

// Student lookup and the separate academic, financial, certificate, and payment views.
// Keep the static path above students/{studentCode} so it is not captured as a student code.
Route::get('students/search', [StudentController::class, 'billingSearch'])
    ->middleware([\App\Http\Middleware\RequireBillingBranch::class, 'permission:finance.student_payments.view'])->name('students.finance.search');
Route::get('students', [StudentController::class, 'index'])->middleware('permission:academy.students.view')->name('students.index');
Route::get('students/{studentCode}', [StudentController::class, 'show'])->middleware('permission:academy.students.view')->name('students.show');
Route::get('students/{studentCode}/enrollment-lookup', [StudentEnrollmentController::class, 'lookup'])
    ->middleware('permission:academy.enrollments.view')->name('students.enrollments.lookup');
Route::get('students/{studentCode}/academic', [StudentAcademicOverviewController::class, 'student'])
    ->middleware('permission:academy.academic_progress.view')->name('students.academic');
Route::get('students/{studentCode}/certificates', [CertificateOverviewController::class, 'student'])
    ->middleware('permission:academy.certificates.view')->name('students.certificates');
Route::get('students/{studentCode}/financial-summary', [StudentFinancialOverviewController::class, 'student'])
    ->middleware('permission:finance.student_financial_summary.view')->name('students.financial-summary');
Route::get('students/{studentCode}/payments', [StudentPaymentHistoryController::class, 'index'])
    ->middleware('permission:finance.student_payments.view')->name('students.payments');
Route::get('students/{studentCode}/payments/summary', [StudentPaymentHistoryController::class, 'summary'])
    ->middleware('permission:finance.student_payments.view')->name('students.payments.summary');
Route::post('students/admissions', [StudentAdmissionController::class, 'store'])
    ->middleware('permission:academy.students.admit')->name('students.admissions.store');
// Keep the singular path as a compatibility alias for existing admission clients.
Route::post('student/admission', [StudentAdmissionController::class, 'store'])
    ->middleware('permission:academy.students.admit')->name('student.admission.store');
Route::post('students/{studentCode}/enrollments', [StudentEnrollmentController::class, 'store'])
    ->middleware(['permission:academy.enrollments.create', 'throttle:student-payment-submissions'])
    ->name('students.enrollments.store');

// Enrollment assignment and status changes are recorded independently per enrollment.
Route::get('enrollments', [EnrollmentController::class, 'index'])
    ->middleware('permission:academy.enrollment_management.view')
    ->name('enrollments.index');
Route::patch('enrollments/{enrollment}/batch', [EnrollmentController::class, 'transferBatch'])
    ->middleware('permission:academy.enrollments.transfer_batch')
    ->name('enrollments.batch.transfer');
Route::put('enrollments/{enrollment}/assignment', [EnrollmentController::class, 'updateAssignment'])
    ->middleware('permission:academy.enrollments.update_assignment')
    ->name('enrollments.assignment.update');
Route::get('enrollments/{enrollment}/history', [EnrollmentController::class, 'history'])
    ->middleware('permission:academy.enrollments.view')->name('enrollments.history');
Route::patch('enrollments/{enrollment}/status', [EnrollmentController::class, 'updateStatus'])
    ->middleware('permission:academy.enrollments.update_status')
    ->name('enrollments.status.update');
Route::delete('enrollments/{enrollment}', [EnrollmentController::class, 'destroy'])
    ->middleware('permission:academy.enrollments.delete')
    ->name('enrollments.destroy');
Route::get('enrollments/{enrollment}/academic', [StudentAcademicOverviewController::class, 'enrollment'])
    ->middleware('permission:academy.academic_progress.view')->name('enrollments.academic');
Route::get('enrollments/{enrollment}/financial-summary', [StudentFinancialOverviewController::class, 'enrollment'])
    ->middleware('permission:finance.student_financial_summary.view')->name('enrollments.financial-summary');
Route::get('enrollments/{enrollment}/certificates', [CertificateOverviewController::class, 'enrollment'])
    ->middleware('permission:academy.certificates.view')->name('enrollments.certificates');
Route::get('enrollments/{enrollment}/stage-certificates/eligibility', [CertificateManagementController::class, 'stageEligibility'])
    ->middleware('permission:academy.certificates.view')->name('enrollments.stage-certificates.eligibility');
Route::post('enrollments/{enrollment}/stages/{stageRecord}/certificates', [CertificateManagementController::class, 'issueForSemester'])
    ->middleware('permission:academy.certificates.issue')
    ->name('enrollments.stages.certificates.store');
Route::get('certificates/{certificate}', [CertificateOverviewController::class, 'show'])
    ->middleware('permission:academy.certificates.view')->name('certificates.show');
// Payment keys use a source prefix, such as tuition-42 or expense-42, to identify the table.
Route::get('student-payments/{paymentKey}', [StudentPaymentHistoryController::class, 'show'])
    ->where('paymentKey', '(tuition|expense)-[0-9]+')
    ->middleware('permission:finance.student_payments.view')->name('student-payments.show');

// Academic routes operate on the selected enrollment and its own stage records.
Route::prefix('enrollments/{enrollment}')
    ->name('enrollments.academics.')
    ->controller(AcademicProgressController::class)
    ->group(function (): void {
        Route::get('academic-progress', 'show')->middleware('permission:academy.academic_progress.view')->name('show');
        Route::patch('stages/{stageRecord}', 'updateStageStatus')->middleware('permission:academy.academic_progress.update_stage_status')->name('stages.status.update');
        Route::post('stages/{stageRecord}/advance', 'advance')->middleware('permission:academy.academic_progress.advance_stage')->name('stages.advance');
        Route::get('stages/{stageRecord}/exam-eligibility', 'examEligibility')->middleware('permission:academy.academic_progress.view')->name('stages.exam-eligibility');
        Route::post('stages/{stageRecord}/exams', 'recordExamAttempt')->middleware('permission:academy.academic_progress.record_exam_attempt')->name('stages.exams.store');
        Route::post('academic-exceptions', 'requestException')->middleware('permission:academy.academic_progress.request_exception')->name('exceptions.store');
        Route::post('complete', 'complete')->middleware('permission:academy.academic_progress.complete_enrollment')->name('complete');
        Route::get('certificate-eligibility', 'certificateEligibility')->middleware('permission:academy.certificates.view')->name('certificate-eligibility');
    });

// Decisions and published results are addressed by their individual record IDs.
Route::patch('academic-exceptions/{exception}/decision', [AcademicProgressController::class, 'decideException'])
    ->middleware('permission:academy.academic_exceptions.decide')->name('academic-exceptions.decision');
Route::patch('exam-records/{exam}/result', [AcademicProgressController::class, 'publishExamResult'])
    ->middleware('permission:academy.exam_results.publish')->name('exam-records.result.update');

// Record student contact history and membership in enrollment-related communication groups.
Route::prefix('students/{studentCode}')
    ->name('students.communications.')
    ->controller(StudentCommunicationController::class)
    ->group(function (): void {
        Route::get('communication-context', 'context')->middleware('permission:academy.student_communications.view')->name('context');
        Route::get('communications', 'index')->middleware('permission:academy.student_communications.view')->name('index');
        Route::post('communications', 'store')->middleware('permission:academy.student_communications.create')->name('store');
        Route::get('communication-groups', 'availableGroups')->middleware('permission:academy.communication_groups.view')->name('groups.available');
        Route::get('communication-groups/memberships', 'memberships')->middleware('permission:academy.communication_groups.view')->name('groups.memberships');
        Route::post('communication-groups/{group}', 'joinGroup')->middleware('permission:academy.communication_groups.join')->name('groups.join');
        Route::delete('communication-groups/{group}', 'leaveGroup')->middleware('permission:academy.communication_groups.leave')->name('groups.leave');
    });

// Student notifications can be created, synchronized, listed, and marked as read.
Route::prefix('students/{studentCode}/notifications')
    ->name('students.notifications.')
    ->controller(StudentNotificationController::class)
    ->group(function (): void {
        Route::get('/', 'index')->middleware('permission:academy.student_notifications.view')->name('index');
        Route::post('/', 'store')->middleware('permission:academy.student_notifications.create')->name('store');
        Route::post('/synchronize', 'synchronize')->middleware('permission:academy.student_notifications.synchronize')->name('synchronize');
        Route::patch('/{notification}/read', 'markRead')->middleware('permission:academy.student_notifications.mark_read')->name('read');
    });

// Retain the existing student profile edit paths for current clients.
Route::get('student/{studentCode}/edit', [StudentUpdateController::class, 'edit'])
    ->middleware('permission:academy.students.view')->name('student.edit.show');
Route::put('student/{studentCode}/edit', [StudentUpdateController::class, 'update'])
    ->middleware('permission:academy.students.update')->name('student.edit.update');

});
