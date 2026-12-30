<?php

namespace App\Modules\Academy\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Requests\StudentAdmissionRequest;
use App\Modules\Academy\Services\Admissions\StudentAdmissionService;
use App\Modules\Academy\Services\Students\StudentIdentifierService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class StudentAdmissionController extends Controller
{
    public function checkPhone(Request $request, StudentIdentifierService $studentIdentifiers): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'phone' => ['required', 'string', 'regex:/^01[3-9][0-9]{8}$/'],
        ])->validate();

        return response()->json([
            'available' => ! $studentIdentifiers->phoneIsTaken($validated['phone']),
        ]);
    }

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
