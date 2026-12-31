<?php

namespace App\Modules\Academy\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Services\Dashboard\DashboardOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Returns the live summary displayed in the dashboard header. */
class DashboardOverviewController extends Controller
{
    public function __invoke(Request $request, DashboardOverviewService $overview): JsonResponse
    {
        $user = $request->user();
        $canViewAdmission = $user?->is_super_admin || $user?->permissions()->where('guard_name', 'web')->where('name', 'dashboard.admission_analytics.view')->exists();
        $canViewRevenue = $user?->is_super_admin || $user?->permissions()->where('guard_name', 'web')->where('name', 'dashboard.revenue_analytics.view')->exists();

        return response()->json(['data' => $overview->summary($canViewAdmission, $canViewRevenue)]);
    }
}
