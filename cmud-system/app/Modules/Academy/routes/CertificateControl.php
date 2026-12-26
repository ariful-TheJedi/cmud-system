<?php

use App\Modules\Academy\Controllers\CertificateControl\CertificateIssueController;
use App\Modules\Academy\Controllers\CertificateControl\CertificateReissueController;
use App\Modules\Academy\Controllers\CertificateControl\CertificateRosterController;
use Illuminate\Support\Facades\Route;

// Every mutation is an authenticated, explicit staff action within the user's branch.
Route::prefix('certificate-control')->name('certificate-control.')->middleware(['web', 'auth'])
    ->where(['enrollment' => '[0-9]+', 'stageRecord' => '[0-9]+', 'certificate' => '[0-9]+', 'reissueRequest' => '[0-9]+'])
    ->group(function (): void {
        Route::get('options', [CertificateRosterController::class, 'options'])->middleware('permission:academy.certificates.view')->name('options');
        Route::get('passed-students', [CertificateRosterController::class, 'index'])->middleware('permission:academy.certificates.view')->name('passed-students');
        Route::get('enrollments/{enrollment}', [CertificateRosterController::class, 'enrollment'])->middleware('permission:academy.certificates.view')->name('enrollments.show');
        Route::get('certificates/{certificate}', [CertificateRosterController::class, 'certificate'])->middleware('permission:academy.certificates.view')->name('certificates.show');
        Route::post('enrollments/{enrollment}/stages/{stageRecord}/issue', [CertificateIssueController::class, 'issue'])->middleware('permission:academy.certificates.issue')->name('certificates.issue');
        Route::post('certificates/{certificate}/deliver', [CertificateIssueController::class, 'deliver'])->middleware('permission:academy.certificates.deliver')->name('certificates.deliver');
        Route::post('certificates/{certificate}/reissue-requests', [CertificateReissueController::class, 'store'])->middleware('permission:academy.certificate_reissues.request')->name('reissues.store');
        Route::get('reissue-requests/{reissueRequest}', [CertificateReissueController::class, 'show'])->middleware('permission:academy.certificate_reissues.view')->name('reissues.show');
        Route::post('reissue-requests/{reissueRequest}/review', [CertificateReissueController::class, 'review'])->middleware('permission:academy.certificate_reissues.review')->name('reissues.review');
        Route::post('reissue-requests/{reissueRequest}/decision', [CertificateReissueController::class, 'decide'])->middleware('permission:academy.certificate_reissues.decide')->name('reissues.decide');
        Route::post('reissue-requests/{reissueRequest}/reissue', [CertificateReissueController::class, 'reissue'])->middleware('permission:academy.certificate_reissues.issue')->name('reissues.issue');
        Route::post('reissue-requests/{reissueRequest}/deliver', [CertificateReissueController::class, 'deliver'])->middleware('permission:academy.certificate_reissues.deliver')->name('reissues.deliver');
    });
