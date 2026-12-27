<?php

namespace App\Modules\Academy\Certificate\Providers;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateDelivery;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Certificate\CertificateTemplate;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class CertificateServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Keep persisted audit subjects readable and their stored identities stable after the namespace move.
        Relation::morphMap([
            'App\\Models\\Academy\\Certificate' => Certificate::class,
            'App\\Models\\Academy\\CertificateTemplate' => CertificateTemplate::class,
            'App\\Models\\Academy\\CertificateDelivery' => CertificateDelivery::class,
            'App\\Models\\Academy\\CertificateReissueRequest' => CertificateReissueRequest::class,
            'App\\Modules\\Academy\\Certificate\\Models\\Certificate' => Certificate::class,
            'App\\Modules\\Academy\\Certificate\\Models\\CertificateTemplate' => CertificateTemplate::class,
            'App\\Modules\\Academy\\Certificate\\Models\\CertificateDelivery' => CertificateDelivery::class,
            'App\\Modules\\Academy\\Certificate\\Models\\CertificateReissueRequest' => CertificateReissueRequest::class,
        ]);
    }
}
