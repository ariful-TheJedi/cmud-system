<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Certificate\Requests\IssueCertificateRequest;
use App\Modules\Academy\Certificate\Requests\RecordCertificateDeliveryRequest;
use App\Modules\Academy\Certificate\Services\CertificateWorkflowService;
use Illuminate\Http\JsonResponse;

class CertificateIssueController extends Controller
{
    public function issueEnrollment(IssueCertificateRequest $request, int $enrollment, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->issue($enrollment, null, $request->validated(), $request->user())], 201);
    }

    public function issue(IssueCertificateRequest $request, int $enrollment, int $stageRecord, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->issue($enrollment, $stageRecord, $request->validated(), $request->user())], 201);
    }

    public function deliver(RecordCertificateDeliveryRequest $request, int $certificate, CertificateWorkflowService $workflow): JsonResponse
    {
        return response()->json(['data' => $workflow->deliverOriginal($certificate, $request->validated(), $request->user())], 201);
    }
}
