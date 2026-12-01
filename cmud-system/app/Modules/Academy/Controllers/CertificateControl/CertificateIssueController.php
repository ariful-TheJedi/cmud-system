<?php

namespace App\Modules\Academy\Controllers\CertificateControl;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Requests\CertificateControl\IssueCertificateRequest;
use App\Modules\Academy\Requests\CertificateControl\RecordCertificateDeliveryRequest;
use App\Modules\Academy\Services\CertificateControl\CertificateWorkflowService;
use Illuminate\Http\JsonResponse;

class CertificateIssueController extends Controller
{
    public function issue(IssueCertificateRequest $request, int $enrollment, int $stageRecord, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->issue($enrollment, $stageRecord, $request->validated(), $request->user())], 201);
    }

    public function deliver(RecordCertificateDeliveryRequest $request, int $certificate, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->deliverOriginal($certificate, $request->validated(), $request->user())], 201);
    }
}
