<?php

namespace App\Modules\Report\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Report\Requests\ReportFilterRequest;
use App\Modules\Report\Services\ReportService;
use Illuminate\Http\JsonResponse;

/** HTTP endpoints for report summaries and their transaction records. */
class ReportController extends Controller
{
    public function studentRevenue(ReportFilterRequest $request, ReportService $reports): JsonResponse
    {
        return response()->json(['data' => $reports->studentRevenue($request->validated(), $request->user())]);
    }

    public function studentRevenueTransactions(ReportFilterRequest $request, ReportService $reports): JsonResponse
    {
        return response()->json(['data' => $reports->studentRevenueTransactions($request->validated(), $request->user())]);
    }

    public function instituteExpenditure(ReportFilterRequest $request, ReportService $reports): JsonResponse
    {
        return response()->json(['data' => $reports->instituteExpenditure($request->validated(), $request->user())]);
    }

    public function instituteExpenditureTransactions(ReportFilterRequest $request, ReportService $reports): JsonResponse
    {
        return response()->json(['data' => $reports->instituteExpenditureTransactions($request->validated(), $request->user())]);
    }

    public function incomeVsExpense(ReportFilterRequest $request, ReportService $reports): JsonResponse
    {
        return response()->json(['data' => $reports->incomeVsExpense($request->validated(), $request->user())]);
    }
}
