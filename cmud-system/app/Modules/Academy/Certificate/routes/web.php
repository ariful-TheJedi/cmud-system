<?php

use App\Modules\Academy\Certificate\Controllers\CertificateControlPageController;
use App\Modules\Academy\Certificate\Controllers\CertificateDocumentController;
use App\Modules\Academy\Certificate\Controllers\CertificateTemplateController;
use Illuminate\Support\Facades\Route;

Route::get('academy/certificates/documents/{generation}', [CertificateDocumentController::class, 'preview'])
    ->whereUuid('generation')->middleware(['auth', 'permission:academy.certificates.view', 'permission:academy.certificates.print'])
    ->name('certificate-control.documents.preview');

Route::middleware(['auth'])->group(function (): void {
    Route::get('/academy/certificates', CertificateControlPageController::class)
        ->middleware(['page-access:academy,certificates', 'permission:academy.certificates.view'])
        ->name('academy.certificates');

    Route::inertia('/academy/certificates/experimental', 'academy/certificate/experiment')
        ->middleware('page-access:academy,certificates')
        ->name('academy.certificates.experimental');
});

// Inertia writes use the web stack, not the certificate issuance JSON API.
Route::prefix('academy/certificates/templates')->name('academy.certificates.templates.')
    ->where(['template' => '[0-9]+'])
    ->middleware(['auth', 'permission:academy.certificates.view'])->controller(CertificateTemplateController::class)
    ->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::post('', 'store')->middleware('permission:academy.certificate_templates.upload')->name('store');
        Route::patch('{template}', 'update')->middleware('permission:academy.certificate_templates.update')->name('update');
        Route::post('{template}/replace', 'replace')->middleware('permission:academy.certificate_templates.replace')->name('replace');
        Route::patch('{template}/default', 'setDefault')->middleware('permission:academy.certificate_templates.manage_default')->name('default');
        Route::patch('{template}/status', 'status')->middleware('permission:academy.certificate_templates.change_status')->name('status');
        Route::delete('{template}', 'destroy')->middleware('permission:academy.certificate_templates.delete')->name('destroy');
        Route::get('{template}/view', 'view')->name('view');
        Route::get('{template}/preview', 'preview')->name('preview');
        Route::get('{template}/download', 'download')->name('download');
    });
