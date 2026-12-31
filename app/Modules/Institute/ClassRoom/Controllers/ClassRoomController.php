<?php

namespace App\Modules\Institute\ClassRoom\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Institute\ClassRoom\Requests\IndexClassRoomRequest;
use App\Modules\Institute\ClassRoom\Requests\StoreClassRoomRequest;
use App\Modules\Institute\ClassRoom\Requests\UpdateClassRoomRequest;
use App\Modules\Institute\ClassRoom\Services\ClassRoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** HTTP boundary for classroom room records and their machine details. */
class ClassRoomController extends Controller
{
    public function index(IndexClassRoomRequest $request, ClassRoomService $rooms): JsonResponse
    {
        return response()->json(['data' => $rooms->list($request->validated())]);
    }

    public function options(ClassRoomService $rooms): JsonResponse
    {
        return response()->json(['data' => ['branches' => $rooms->options()]]);
    }

    public function show(int $classRoom, ClassRoomService $rooms): JsonResponse
    {
        return response()->json(['data' => $rooms->find($classRoom)]);
    }

    public function store(StoreClassRoomRequest $request, ClassRoomService $rooms): JsonResponse
    {
        return response()->json(['data' => $rooms->create($request->validated())], Response::HTTP_CREATED);
    }

    public function update(UpdateClassRoomRequest $request, int $classRoom, ClassRoomService $rooms): JsonResponse
    {
        return response()->json(['data' => $rooms->update($classRoom, $request->validated())]);
    }

    public function destroy(int $classRoom, ClassRoomService $rooms): Response
    {
        $rooms->delete($classRoom);

        return response()->noContent();
    }
}
