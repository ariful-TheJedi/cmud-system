<?php

use App\Modules\Academy\Services\AcademicProgress\AcademicProgressService;
use App\Modules\Academy\Services\Communications\StudentCommunicationService;
use App\Modules\Academy\Services\Communications\StudentNotificationService;
use App\Modules\Finance\Services\StudentFinance\StudentFinancialOverviewService;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

uses(StudentOverviewTestCase::class);

it('preserves certificate contact data and notification lifecycle through the shared services', function (): void {
    $course = $this->createCourse('CONTACT');
    $template = $this->createCertificateTemplate($course, 'CONTACT');
    $enrollment = $this->createEnrollment($course, $this->createBatch($course, 'CONTACT'), 'CONTACT');
    $certificate = $this->createCertificate($enrollment, $template, 'CONTACT', 'issued');
    $finances = app(StudentFinancialOverviewService::class);

    $context = app(StudentCommunicationService::class)->contactContext(
        $this->student,
        app(AcademicProgressService::class),
        $finances,
    );

    expect($context['certificates'])->toBe([[
        'id' => $certificate->id,
        'enrollment_id' => $enrollment->id,
        'certificate_number' => $certificate->certificate_number,
        'name' => $template->name,
        'status' => 'issued',
    ]]);

    $notifications = app(StudentNotificationService::class);
    $notifications->synchronize($this->student, $finances);
    $notifications->synchronize($this->student, $finances);

    $alerts = $this->student->notifications()->where('type', 'certificate_status')->get();
    expect($alerts)->toHaveCount(1)
        ->and($alerts->first()->message)->toBe('Certificate '.$certificate->certificate_number.' is issued.')
        ->and($alerts->first()->data)->toBe(['certificate_status' => 'issued'])
        ->and($alerts->first()->resolved_at)->toBeNull();

    $certificate->update(['status' => 'delivered', 'delivered_at' => now()]);
    $notifications->synchronize($this->student, $finances);

    expect($alerts->first()->fresh()->resolved_at)->not->toBeNull();
});
