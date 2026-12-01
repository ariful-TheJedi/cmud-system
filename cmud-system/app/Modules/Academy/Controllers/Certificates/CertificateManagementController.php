<?php

namespace App\Modules\Academy\Controllers\Certificates;

use App\Http\Controllers\Controller;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Modules\Academy\Requests\Certificates\CertificateIssueRequest;
use App\Modules\Academy\Services\CertificateControl\CertificateAccessService;
use App\Modules\Academy\Services\Certificates\CertificateManagementService;
use Illuminate\Http\JsonResponse;

/** Exposes enrollment-scoped semester certificate eligibility and issuance. */
class CertificateManagementController extends Controller
{
    public function stageEligibility(
        Enrollment $enrollment,
        CertificateManagementService $certificates,
    ): JsonResponse {
        return response()->json(['data' => $certificates->stageEligibility($enrollment)]);
    }

    public function issueForSemester(
        CertificateIssueRequest $request,
        Enrollment $enrollment,
        StudentStageRecord $stageRecord,
        CertificateManagementService $certificates,
        CertificateAccessService $access,
    ): JsonResponse {
        // Legacy callers must obey the same branch and nested-ownership rules as Certificate Control.
        $enrollment = $access->enrollment((int) $enrollment->id, $request->user());
        $stageRecord = $access->stage($enrollment, (int) $stageRecord->id);

        return response()->json([
            'data' => $certificates->issueForSemester($enrollment, $stageRecord, $request->validated()),
        ], 201);
    }
}
