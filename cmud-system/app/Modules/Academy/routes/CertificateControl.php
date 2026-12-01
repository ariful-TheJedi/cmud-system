<?php

use App\Modules\Academy\Controllers\CertificateControl\CertificateIssueController;
use App\Modules\Academy\Controllers\CertificateControl\CertificateReissueController;
use App\Modules\Academy\Controllers\CertificateControl\CertificateRosterController;
use Illuminate\Support\Facades\Route;

// Every mutation is an authenticated, explicit staff action within the user's branch.
Route::prefix('certificate-control')->name('certificate-control.')->middleware(['web', 'auth'])
    ->where(['enrollment' => '[0-9]+', 'stageRecord' => '[0-9]+', 'certificate' => '[0-9]+', 'reissueRequest' => '[0-9]+'])
    ->group(function (): void {
        Route::get('passed-students', [CertificateRosterController::class, 'index'])->name('passed-students');
        Route::get('enrollments/{enrollment}', [CertificateRosterController::class, 'enrollment'])->name('enrollments.show');
        Route::get('certificates/{certificate}', [CertificateRosterController::class, 'certificate'])->name('certificates.show');
        Route::post('enrollments/{enrollment}/stages/{stageRecord}/issue', [CertificateIssueController::class, 'issue'])->name('certificates.issue');
        Route::post('certificates/{certificate}/deliver', [CertificateIssueController::class, 'deliver'])->name('certificates.deliver');
        Route::post('certificates/{certificate}/reissue-requests', [CertificateReissueController::class, 'store'])->name('reissues.store');
        Route::get('reissue-requests/{reissueRequest}', [CertificateReissueController::class, 'show'])->name('reissues.show');
        Route::post('reissue-requests/{reissueRequest}/review', [CertificateReissueController::class, 'review'])->name('reissues.review');
        Route::post('reissue-requests/{reissueRequest}/decision', [CertificateReissueController::class, 'decide'])->name('reissues.decide');
        Route::post('reissue-requests/{reissueRequest}/reissue', [CertificateReissueController::class, 'reissue'])->name('reissues.issue');
        Route::post('reissue-requests/{reissueRequest}/deliver', [CertificateReissueController::class, 'deliver'])->name('reissues.deliver');
    });
