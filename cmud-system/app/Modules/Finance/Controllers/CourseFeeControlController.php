<?php

namespace App\Modules\Finance\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Academy\Course;
use App\Modules\Finance\Requests\CourseFeeUpdateRequest;
use App\Modules\Finance\Services\CourseFeeControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseFeeControlController extends Controller
{
    public function index(Request $request, CourseFeeControlService $fees): JsonResponse
    {
        $filters = $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100']]);

        return response()->json($fees->searchCourses($filters['search'] ?? null, $request->integer('per_page', 20)));
    }

    public function update(CourseFeeUpdateRequest $request, Course $course, CourseFeeControlService $fees): JsonResponse
    {
        $price = $fees->updateDefaultFee(
            $course,
            (string) $request->validated('amount'),
            (int) $request->user()->id,
            $request->validated('effective_from'),
        );

        return response()->json(['data' => $price]);
    }
}
