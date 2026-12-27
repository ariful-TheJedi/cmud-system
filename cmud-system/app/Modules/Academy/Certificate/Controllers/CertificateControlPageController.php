<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use App\Modules\Academy\Certificate\Policies\CertificatePrintingPolicy;
use App\Modules\Academy\Certificate\Requests\CertificateRegistryRequest;
use App\Modules\Academy\Certificate\Services\CertificateRecordService;
use App\Modules\Academy\Certificate\Services\CertificateRegistryService;
use Inertia\Inertia;
use Inertia\Response;

class CertificateControlPageController extends Controller
{
    public function __invoke(CertificateRegistryRequest $request, CertificateRecordService $records, CertificateRegistryService $registry, CertificatePrintingPolicy $permissions): Response
    {
        $filters = $request->validated();
        $user = $request->user();
        $passed = $records->roster([...$filters, 'page' => $filters['passed_page'] ?? 1], $user);
        $ready = $registry->listing('ready', [...$filters, 'page' => $filters['ready_page'] ?? 1], $user);
        $delivered = $registry->listing('delivered', [...$filters, 'page' => $filters['delivered_page'] ?? 1], $user);
        $keys = ['academy.certificates.view', 'academy.certificates.issue', 'academy.certificates.print', 'academy.certificates.deliver',
            'academy.certificate_reissues.view', 'academy.certificate_reissues.request', 'academy.certificate_reissues.review',
            'academy.certificate_reissues.decide', 'academy.certificate_reissues.issue', 'academy.certificate_reissues.deliver'];

        return Inertia::render('academy/certificate/index', [
            'passed' => CertificateRegistryService::pageData($passed), 'ready' => $ready, 'delivered' => $delivered,
            'counts' => ['passed' => $passed->total(), ...$ready['counts']],
            'summary' => $records->summary($user), 'filters' => $filters, 'filterOptions' => $records->options($user),
            'documentTypes' => CertificateTemplateType::options(),
            'permissions' => collect($keys)->mapWithKeys(fn ($key) => [$key => $permissions->allows($user, $key)])->all(),
        ]);
    }
}
