<?php

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateDelivery;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Security\AuditLog;
use Illuminate\Database\Eloquent\Relations\Relation;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

uses(StudentOverviewTestCase::class);

it('retains persisted certificate audit identities after relocating the models', function (): void {
    foreach ([
        'App\\Models\\Academy\\Certificate' => Certificate::class,
        'App\\Models\\Academy\\CertificateTemplate' => CertificateTemplate::class,
        'App\\Models\\Academy\\CertificateDelivery' => CertificateDelivery::class,
        'App\\Models\\Academy\\CertificateReissueRequest' => CertificateReissueRequest::class,
        'App\\Modules\\Academy\\Certificate\\Models\\Certificate' => Certificate::class,
        'App\\Modules\\Academy\\Certificate\\Models\\CertificateTemplate' => CertificateTemplate::class,
        'App\\Modules\\Academy\\Certificate\\Models\\CertificateDelivery' => CertificateDelivery::class,
        'App\\Modules\\Academy\\Certificate\\Models\\CertificateReissueRequest' => CertificateReissueRequest::class,
    ] as $storedType => $modelClass) {
        expect(Relation::getMorphedModel($storedType))->toBe($modelClass)
            ->and((new $modelClass)->getMorphClass())->toBe('App\\Models\\Academy\\'.class_basename($modelClass));
    }
});

it('loads historical audit subjects using the relocated certificate and template models', function (): void {
    $course = $this->createCourse('NAMESPACE');
    $template = $this->createCertificateTemplate($course, 'NAMESPACE');
    $enrollment = $this->createEnrollment($course, $this->createBatch($course, 'NAMESPACE'), 'NAMESPACE');
    $certificate = $this->createCertificate($enrollment, $template, 'NAMESPACE', 'issued');

    foreach ([$template, $certificate] as $subject) {
        foreach (['App\\Models\\Academy\\', 'App\\Modules\\Academy\\Certificate\\Models\\'] as $storedNamespace) {
            $audit = AuditLog::query()->create([
                'actor_user_id' => $this->user->id,
                'action' => 'certificate.namespace-check',
                'description' => 'Verify historical certificate audit subjects after the namespace move.',
                'subject_type' => $storedNamespace.class_basename($subject),
                'subject_id' => $subject->id,
            ]);
            expect($audit->fresh()->subject::class)->toBe($subject::class)
                ->and($audit->fresh()->subject->id)->toBe($subject->id);
        }
    }
});
