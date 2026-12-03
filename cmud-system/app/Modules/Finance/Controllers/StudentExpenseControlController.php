<?php

namespace App\Modules\Finance\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Requests\StudentExpenseControlRequest;
use App\Modules\Finance\Services\StudentExpenseControlService;
use Illuminate\Http\JsonResponse;

/** Thin HTTP layer for the student expense section of Academic Finance Control. */
class StudentExpenseControlController extends Controller
{
    public function index(StudentExpenseControlService $service): JsonResponse
    {
        return response()->json(['data' => $service->index()]);
    }

    public function store(StudentExpenseControlRequest $request, StudentExpenseControlService $service): JsonResponse
    {
        return response()->json(['data' => $service->saveType(null, $request->validated(), $request->user()->id)], 201);
    }

    public function update(StudentExpenseControlRequest $request, int $expenseType, StudentExpenseControlService $service): JsonResponse
    {
        return response()->json(['data' => $service->saveType($expenseType, $request->validated(), $request->user()->id)]);
    }

    public function storePrice(StudentExpenseControlRequest $request, int $expenseType, StudentExpenseControlService $service): JsonResponse
    {
        return response()->json(['data' => $service->savePrice($expenseType, null, $request->validated(), $request->user()->id)], 201);
    }

    public function updatePrice(StudentExpenseControlRequest $request, int $expenseType, int $price, StudentExpenseControlService $service): JsonResponse
    {
        return response()->json(['data' => $service->savePrice($expenseType, $price, $request->validated(), $request->user()->id)]);
    }

    public function approvePrice(StudentExpenseControlRequest $request, int $expenseType, int $price, StudentExpenseControlService $service): JsonResponse
    {
        return response()->json(['data' => $service->approvePrice($expenseType, $price, $request->user()->id)]);
    }
}
