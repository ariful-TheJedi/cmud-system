<?php

namespace App\Modules\Academy\Controllers\ExamControl;

use App\Http\Controllers\Controller;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Models\Academy\CourseStage;
use App\Modules\Academy\Requests\ExamControl\ExamControlBatchRequest;
use App\Modules\Academy\Requests\ExamControl\ExamControlSearchRequest;
use App\Modules\Academy\Requests\ExamControl\ExamControlStatusRequest;
use App\Modules\Academy\Services\ExamControl\ExamControlService;
use App\Modules\Academy\Services\ExamControl\ExamStatusWorkflowService;
use Illuminate\Http\JsonResponse;

class ExamControlController extends Controller
{
    public function batches(ExamControlBatchRequest $request, ExamControlService $examControl): JsonResponse
    {
        return response()->json(['data' => $examControl->batches($request->user(), $request->validated('search'))]);
    }

    public function students(ExamControlSearchRequest $request, ExamControlService $examControl): JsonResponse
    {
        $filters = $request->validated();
        $students = $examControl->students($filters, $request->user());

        return response()->json([
            'data' => $students->items(),
            'summary' => $examControl->summary($filters, $request->user()),
            'meta' => [
                'current_page' => $students->currentPage(),
                'per_page' => $students->perPage(),
                'total' => $students->total(),
                'last_page' => $students->lastPage(),
            ],
        ]);
    }

    public function updateStatus(
        ExamControlStatusRequest $request,
        StudentStageRecord $stageRecord,
        ExamStatusWorkflowService $workflow,
    ): JsonResponse {
        return response()->json(['data' => $workflow->updateStatus($stageRecord->enrollment()->firstOrFail(), $stageRecord, $request->validated())]);
    }

    public function updateEnrollmentStatus(
        ExamControlStatusRequest $request,
        Enrollment $enrollment,
        CourseStage $courseStage,
        ExamStatusWorkflowService $workflow,
    ): JsonResponse {
        return response()->json(['data' => $workflow->updateEnrollmentStageStatus($enrollment, $courseStage, $request->validated())]);
    }
}
