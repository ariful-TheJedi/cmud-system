<?php

namespace App\Modules\Report\Analytics\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Security\User;
use App\Modules\Report\Analytics\Requests\AdmissionAnalyticsRequest;
use App\Modules\Report\Analytics\Services\AdmissionAnalyticsService;
use Illuminate\Http\JsonResponse;

/** Serve branch and period filters for the dashboard's admission analytics. */
class AdmissionAnalyticsController extends Controller
{
    public function __invoke(AdmissionAnalyticsRequest $request, AdmissionAnalyticsService $analytics): JsonResponse
    {
        $filters = $request->validated();
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $analytics->forUser(
            $user,
            $filters['period'],
            ($filters['branch_id'] ?? 'all') === 'all' ? null : (int) $filters['branch_id'],
        )]);
    }
}
