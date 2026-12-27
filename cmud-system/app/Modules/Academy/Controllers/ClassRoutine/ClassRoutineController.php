<?php

namespace App\Modules\Academy\Controllers\ClassRoutine;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Requests\ClassRoutine\IndexClassRoutineRequest;
use App\Modules\Academy\Requests\ClassRoutine\StoreClassRoutineRequest;
use App\Modules\Academy\Requests\ClassRoutine\UpdateClassRoutineRequest;
use App\Modules\Academy\Services\ClassRoutine\ClassRoutineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** HTTP boundary for weekly routine CRUD endpoints. */
class ClassRoutineController extends Controller
{
    public function options(ClassRoutineService $routines): JsonResponse
    {
        return response()->json(['data' => $routines->options()]);
    }

    public function index(IndexClassRoutineRequest $request, ClassRoutineService $routines): JsonResponse
    {
        return response()->json(['data' => $routines->list($request->validated())]);
    }

    public function show(int $classRoutine, ClassRoutineService $routines): JsonResponse
    {
        return response()->json(['data' => $routines->find($classRoutine)]);
    }

    public function store(StoreClassRoutineRequest $request, ClassRoutineService $routines): JsonResponse
    {
        return response()->json([
            'data' => $routines->create($request->validated(), $request->user()?->getAuthIdentifier()),
        ], 201);
    }

    public function update(UpdateClassRoutineRequest $request, int $classRoutine, ClassRoutineService $routines): JsonResponse
    {
        return response()->json(['data' => $routines->update($classRoutine, $request->validated())]);
    }

    public function destroy(int $classRoutine, ClassRoutineService $routines): Response
    {
        $routines->delete($classRoutine);

        return response()->noContent();
    }
}
