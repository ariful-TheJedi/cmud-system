<?php

use App\Modules\Academy\Certificate\Controllers\CertificateDocumentController;
use App\Modules\Academy\Certificate\Controllers\CertificateIssueController;
use App\Modules\Academy\Certificate\Controllers\CertificateManagementController;
use App\Modules\Academy\Certificate\Controllers\CertificateOverviewController;
use App\Modules\Academy\Certificate\Controllers\CertificateRegistryController;
use App\Modules\Academy\Certificate\Controllers\CertificateReissueController;
use App\Modules\Academy\Certificate\Controllers\CertificateRosterController;
use App\Modules\Academy\Certificate\Controllers\ExperimentalCertificateController;
use Illuminate\Support\Facades\Route;

Route::prefix('certificate-control')->name('certificate-control.documents.')->middleware(['web', 'auth', 'permission:academy.certificates.view'])->controller(CertificateDocumentController::class)->group(function (): void {
    Route::get('enrollments/{enrollment}/documents', 'index')->whereNumber('enrollment')->name('index');
    Route::get('certificates/{certificate}/documents/{generation}/history-preview', 'historyPreview')->whereNumber('certificate')->whereUuid('generation')->name('history-preview');
    Route::get('certificates/{certificate}/documents/{generation}/history-file', 'historyFile')->whereNumber('certificate')->whereUuid('generation')->name('history-file');
    Route::get('enrollments/{enrollment}/document-placeholders', 'placeholders')->whereNumber('enrollment')->name('placeholders');
    Route::post('enrollments/{enrollment}/documents', 'generate')->whereNumber('enrollment')->middleware('permission:academy.certificates.print')->name('generate');
    Route::patch('certificates/{certificate}/document-type', 'assign')->whereNumber('certificate')->middleware('permission:academy.certificates.issue')->name('assign-type');
    Route::get('documents/{generation}/download', 'download')->whereUuid('generation')->middleware('permission:academy.certificates.print')->name('download');
    Route::post('documents/{generation}/print', 'print')->whereUuid('generation')->middleware('permission:academy.certificates.print')->name('print');
});

// The lab shares certificate grants but stores only private experimental files, never issuance rows.
Route::prefix('certificate-experiments')->name('certificate-experiments.')->middleware(['web', 'auth'])->group(function (): void {
    Route::get('', [ExperimentalCertificateController::class, 'index'])->middleware('permission:academy.certificates.view')->name('index');
    Route::get('enrollments', [ExperimentalCertificateController::class, 'enrollments'])->middleware('permission:academy.certificates.view')->name('enrollments');
    Route::get('sample', [ExperimentalCertificateController::class, 'sample'])->middleware('permission:academy.certificates.view')->name('sample');
    Route::post('templates', [ExperimentalCertificateController::class, 'store'])->middleware('permission:academy.certificates.issue')->name('store');
    Route::post('templates/{template}/generate', [ExperimentalCertificateController::class, 'generate'])->whereUuid('template')->middleware('permission:academy.certificates.issue')->name('generate');
});

// Every mutation is an authenticated, explicit staff action within the user's branch.
Route::prefix('certificate-control')->name('certificate-control.')->middleware(['web', 'auth'])
    ->where(['enrollment' => '[0-9]+', 'stageRecord' => '[0-9]+', 'certificate' => '[0-9]+', 'reissueRequest' => '[0-9]+'])
    ->group(function (): void {
        Route::get('options', [CertificateRosterController::class, 'options'])->middleware('permission:academy.certificates.view')->name('options');
        Route::get('passed-students', [CertificateRosterController::class, 'index'])->middleware('permission:academy.certificates.view')->name('passed-students');
        Route::get('ready-for-print', [CertificateRegistryController::class, 'ready'])->middleware('permission:academy.certificates.view')->name('ready-for-print');
        Route::get('delivered-certificates', [CertificateRegistryController::class, 'delivered'])->middleware('permission:academy.certificates.view')->name('delivered-certificates');
        Route::get('enrollments/{enrollment}', [CertificateRosterController::class, 'enrollment'])->middleware('permission:academy.certificates.view')->name('enrollments.show');
        Route::get('certificates/{certificate}', [CertificateRosterController::class, 'certificate'])->middleware('permission:academy.certificates.view')->name('certificates.show');
        Route::post('enrollments/{enrollment}/stages/{stageRecord}/issue', [CertificateIssueController::class, 'issue'])->middleware('permission:academy.certificates.issue')->name('certificates.issue');
        Route::post('enrollments/{enrollment}/issue', [CertificateIssueController::class, 'issueEnrollment'])->middleware('permission:academy.certificates.issue')->name('certificates.issue-enrollment');
        Route::post('certificates/{certificate}/deliver', [CertificateIssueController::class, 'deliver'])->middleware('permission:academy.certificates.deliver')->name('certificates.deliver');
        Route::post('certificates/{certificate}/reissue-requests', [CertificateReissueController::class, 'store'])->middleware('permission:academy.certificate_reissues.request')->name('reissues.store');
        Route::get('reissue-requests/{reissueRequest}', [CertificateReissueController::class, 'show'])->middleware('permission:academy.certificate_reissues.view')->name('reissues.show');
        Route::post('reissue-requests/{reissueRequest}/review', [CertificateReissueController::class, 'review'])->middleware('permission:academy.certificate_reissues.review')->name('reissues.review');
        Route::post('reissue-requests/{reissueRequest}/decision', [CertificateReissueController::class, 'decide'])->middleware('permission:academy.certificate_reissues.decide')->name('reissues.decide');
        Route::post('reissue-requests/{reissueRequest}/reissue', [CertificateReissueController::class, 'reissue'])->middleware('permission:academy.certificate_reissues.issue')->name('reissues.issue');
        Route::post('reissue-requests/{reissueRequest}/deliver', [CertificateReissueController::class, 'deliver'])->middleware('permission:academy.certificate_reissues.deliver')->name('reissues.deliver');
    });

// Enrollment and student certificate endpoints retain their existing public contracts.
Route::middleware(['web', 'auth'])->group(function (): void {

    Route::get('students/{studentCode}/certificates', [CertificateOverviewController::class, 'student'])
        ->middleware('permission:academy.certificates.view')->name('students.certificates');

    Route::get('enrollments/{enrollment}/certificates', [CertificateOverviewController::class, 'enrollment'])
        ->middleware('permission:academy.certificates.view')->name('enrollments.certificates');

    Route::get('enrollments/{enrollment}/stage-certificates/eligibility', [CertificateManagementController::class, 'stageEligibility'])
        ->middleware('permission:academy.certificates.view')->name('enrollments.stage-certificates.eligibility');

    Route::post('enrollments/{enrollment}/stages/{stageRecord}/certificates', [CertificateManagementController::class, 'issueForSemester'])
        ->middleware('permission:academy.certificates.issue')
        ->name('enrollments.stages.certificates.store');

    Route::get('certificates/{certificate}', [CertificateOverviewController::class, 'show'])
        ->middleware('permission:academy.certificates.view')->name('certificates.show');

    Route::get('enrollments/{enrollment}/certificate-eligibility', [CertificateManagementController::class, 'certificateEligibility'])
        ->middleware('permission:academy.certificates.view')->name('enrollments.academics.certificate-eligibility');
});
