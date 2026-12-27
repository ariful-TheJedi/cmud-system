<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Modules\Academy\Certificate\Requests\CreateCertificateReissueRequest;
use App\Modules\Academy\Certificate\Requests\DecideCertificateReissueRequest;
use App\Modules\Academy\Certificate\Requests\RecordCertificateDeliveryRequest;
use App\Modules\Academy\Certificate\Requests\RecordCertificateReissueRequest;
use App\Modules\Academy\Certificate\Services\CertificateAccessService;
use App\Modules\Academy\Certificate\Services\CertificateRecordService;
use App\Modules\Academy\Certificate\Services\CertificateWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateReissueController extends Controller
{
    public function store(CreateCertificateReissueRequest $request, int $certificate, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->apply($certificate, $request->validated(), $request->user())], 201);
    }

    public function show(Request $request, int $reissueRequest, CertificateAccessService $access, CertificateRecordService $records): JsonResponse
    {
        $application = CertificateReissueRequest::query()->findOrFail($reissueRequest);
        $access->certificate((int) $application->original_certificate_id, $request->user());

        return response()->json(['data' => ['application' => $records->application($application), 'context' => $records->show((int) $application->original_certificate_id, $request->user())]]);
    }

    public function review(Request $request, int $reissueRequest, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->review($reissueRequest, $request->user())]);
    }

    public function decide(DecideCertificateReissueRequest $request, int $reissueRequest, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->decide($reissueRequest, $request->validated(), $request->user())]);
    }

    public function reissue(RecordCertificateReissueRequest $request, int $reissueRequest, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->reissue($reissueRequest, $request->validated(), $request->user())]);
    }

    public function deliver(RecordCertificateDeliveryRequest $request, int $reissueRequest, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->deliverReissue($reissueRequest, $request->validated(), $request->user())], 201);
    }
}
