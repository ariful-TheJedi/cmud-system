<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Enrollment;
use App\Modules\Academy\Certificate\Services\CertificateOverviewService;
use App\Modules\Academy\Services\Students\StudentSearchService;
use Illuminate\Http\JsonResponse;

class CertificateOverviewController extends Controller
{
    public function enrollment(
        Enrollment $enrollment,
        CertificateOverviewService $certificates,
    ): JsonResponse {
        return response()->json(['data' => $certificates->forEnrollment($enrollment)]);
    }

    public function student(
        string $studentCode,
        StudentSearchService $students,
        CertificateOverviewService $certificates,
    ): JsonResponse {
        return response()->json([
            'data' => $certificates->forStudent($students->findByCode($studentCode)),
        ]);
    }

    public function show(Certificate $certificate, CertificateOverviewService $certificates): JsonResponse
    {
        return response()->json(['data' => $certificates->find($certificate)]);
    }
}
