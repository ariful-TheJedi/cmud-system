<?php

use App\Modules\Academy\Controllers\ExamControl\ExamControlController;
use Illuminate\Support\Facades\Route;

// Exam control is isolated so its routes and dependencies can evolve together.
Route::prefix('exam-control')->name('exam-control.')->middleware(['web', 'auth'])->group(function (): void {
    Route::get('batches', [ExamControlController::class, 'batches'])->middleware('permission:academy.exams.view')->name('batches.index');
    Route::get('students', [ExamControlController::class, 'students'])->middleware('permission:academy.exams.view')->name('students.index');
    Route::patch('enrollments/{enrollment}/stages/{courseStage}/status', [ExamControlController::class, 'updateEnrollmentStatus'])->middleware('permission:academy.exams.update_status')->name('enrollments.stages.status.update');
    // Keep the old stage route available while clients move to the enrollment-scoped URL.
    Route::patch('stages/{stageRecord}/status', [ExamControlController::class, 'updateStatus'])->middleware('permission:academy.exams.update_status')->name('stages.status.update');
});
