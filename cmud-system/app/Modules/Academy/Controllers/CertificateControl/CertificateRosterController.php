<?php

namespace App\Modules\Academy\Controllers\CertificateControl;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Requests\CertificateControl\CertificateRosterRequest;
use App\Modules\Academy\Services\CertificateControl\CertificateRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateRosterController extends Controller
{
    public function options(Request $request, CertificateRecordService $records): JsonResponse
    {
        return response()->json(['data' => $records->options($request->user())]);
    }

    public function index(CertificateRosterRequest $request, CertificateRecordService $records): JsonResponse
    {
        $roster = $records->roster($request->validated(), $request->user());

        return response()->json(['data' => $roster->items(), 'summary' => $records->summary($request->user()), 'meta' => [
            'current_page' => $roster->currentPage(), 'last_page' => $roster->lastPage(),
            'per_page' => $roster->perPage(), 'total' => $roster->total(),
        ]]);
    }

    public function enrollment(Request $request, int $enrollment, CertificateRecordService $records): JsonResponse
    {
        return response()->json(['data' => $records->enrollment($enrollment, $request->user())]);
    }

    public function certificate(Request $request, int $certificate, CertificateRecordService $records): JsonResponse
    {
        return response()->json(['data' => $records->show($certificate, $request->user())]);
    }
}
