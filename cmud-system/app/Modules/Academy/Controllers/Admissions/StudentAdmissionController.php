<?php

namespace App\Modules\Academy\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Requests\StudentAdmissionRequest;
use App\Modules\Academy\Services\Admissions\StudentAdmissionService;
use Illuminate\Http\JsonResponse;

class StudentAdmissionController extends Controller
{
    public function store(StudentAdmissionRequest $request, StudentAdmissionService $admissions): JsonResponse
    {
        $student = $admissions->admit($request->validated());

        return response()->json([
            'data' => [
                'student' => [
                    'student_code' => $student->student_code,
                    'full_name' => $student->full_name,
                    'is_admu' => $student->is_admu,
                ],
            ],
        ], 201);
    }
}
