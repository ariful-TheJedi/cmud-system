<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Modules\Academy\Certificate\Requests\CertificateIssueRequest;
use App\Modules\Academy\Certificate\Services\CertificateAccessService;
use App\Modules\Academy\Certificate\Services\CertificateManagementService;
use App\Modules\Academy\Services\AcademicProgress\AcademicProgressService;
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

    public function certificateEligibility(
        Enrollment $enrollment,
        AcademicProgressService $academics,
    ): JsonResponse {
        return response()->json(['data' => $academics->certificateEligibility($enrollment)]);
    }
}
