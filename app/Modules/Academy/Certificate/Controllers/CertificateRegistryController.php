<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Certificate\Requests\CertificateRegistryRequest;
use App\Modules\Academy\Certificate\Services\CertificateRegistryService;
use Illuminate\Http\JsonResponse;

class CertificateRegistryController extends Controller
{
    public function ready(CertificateRegistryRequest $request, CertificateRegistryService $registry): JsonResponse
    {
        return response()->json($registry->listing('ready', $request->validated(), $request->user()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function delivered(CertificateRegistryRequest $request, CertificateRegistryService $registry): JsonResponse
    {
        return response()->json($registry->listing('delivered', $request->validated(), $request->user()))
            ->header('Cache-Control', 'private, no-store');
    }
}
