<?php

namespace App\Modules\Academy\Controllers\Enrollments;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Requests\CertificateOnlyEnrollmentRequest;
use App\Modules\Academy\Requests\StudentEnrollmentRequest;
use App\Modules\Academy\Services\Enrollments\StudentEnrollmentService;
use App\Modules\Academy\Services\Students\StudentSearchService;
use App\Modules\Finance\Services\StudentFinance\StudentPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class StudentEnrollmentController extends Controller
{
    public function storeCertificateOnly(
        CertificateOnlyEnrollmentRequest $request,
        string $studentCode,
        StudentSearchService $students,
        StudentEnrollmentService $enrollments,
    ): JsonResponse {
        $student = $students->findByCode($studentCode);
        $enrollment = $enrollments->enrollCertificateOnly($student, $request->validated());

        return response()->json([
            'data' => [
                'student_code' => $student->student_code,
                'enrollment' => [
                    'id' => $enrollment->id,
                    'enrollment_code' => $enrollment->enrollment_code,
                    'course_id' => $enrollment->course_id,
                    'branch_id' => $enrollment->branch_id,
                    'batch_id' => null,
                    'enrollment_date' => $enrollment->getRawOriginal('enrollment_date'),
                    'status' => $enrollment->getRawOriginal('status'),
                    'is_active' => $enrollment->is_active,
                    'certificate_only' => true,
                    'initial_payment_required' => false,
                ],
            ],
            'message' => 'Certificate-only course assigned successfully.',
        ], 201);
    }

    /** Resolve a student ID before enrollment and return only enrollment form details. */
    public function lookup(
        string $studentCode,
        StudentSearchService $students,
        StudentEnrollmentService $enrollments,
    ): JsonResponse {
        $student = $students->findByCode($studentCode);
        $branch = $student->admissionBranch()->first(['id', 'name']);
        $status = (string) $student->getRawOriginal('status');

        return response()->json([
            'data' => [
                'student_code' => $student->student_code,
                'full_name' => $student->full_name,
                'phone' => $student->phone,
                'is_admu' => (bool) $student->is_admu,
                'status' => $status,
                'eligible_for_enrollment' => in_array($status, ['registered', 'active'], true),
                'unavailable_course_ids' => $enrollments->unavailableCourseIds($student),
                'admission_branch' => $branch ? [
                    'id' => $branch->id,
                    'name' => $branch->name,
                ] : null,
            ],
        ]);
    }

    public function store(
        StudentEnrollmentRequest $request,
        string $studentCode,
        StudentSearchService $students,
        StudentEnrollmentService $enrollments,
        StudentPaymentService $payments,
    ): JsonResponse {
        $student = $students->findByCode($studentCode);
        $validated = $request->validated();
        // Enrollment and initial receipt are one unit: a failed payment leaves no enrollment behind.
        // Hold the shared mobile-payment lock until enrollment and receipt both commit.
        [$enrollment, $initialPayment] = $payments->withPaymentProcessingLock($validated, fn (): array => DB::transaction(function () use ($student, $validated, $enrollments, $payments, $request): array {
            $enrollment = $enrollments->enroll($student, [
                'enrollment_code' => trim((string) $validated['enrollment_code']),
                'course_id' => (int) $validated['course_id'],
                'batch_id' => (int) $validated['batch_id'],
                'enrollment_date' => (string) $validated['enrollment_date'],
                'tuition_waiver_amount' => (string) ($validated['tuition_waiver_amount'] ?? '0'),
                'tuition_waiver_reason' => $validated['tuition_waiver_reason'] ?? null,
            ]);
            $payment = $payments->createTuitionPayment([
                'student_id' => $student->student_code,
                'enrollment_id' => $enrollment->id,
                'amount' => (string) $validated['amount'],
                'paid_at' => (string) $validated['paid_at'],
                'payment_method_id' => (int) $validated['payment_method_id'],
                'transaction_reference' => $validated['transaction_reference'] ?? null,
                'payer_phone' => $validated['payer_phone'] ?? null,
                'notes' => $validated['payment_notes'] ?? 'Initial tuition payment at enrollment.',
                'idempotency_key' => 'INITIAL-'.hash('sha256', (string) $validated['enrollment_code']),
            ], $request->user());

            return [$enrollment->fresh(), $payment];
        }));

        return response()->json([
            'data' => [
                'student_code' => $student->student_code,
                'enrollment' => [
                    'id' => $enrollment->id,
                    'enrollment_code' => $enrollment->enrollment_code,
                    'course_id' => $enrollment->course_id,
                    'batch_id' => $enrollment->batch_id,
                    'branch_id' => $enrollment->branch_id,
                    'enrollment_date' => $enrollment->getRawOriginal('enrollment_date'),
                    'expected_completion_on' => $enrollment->getRawOriginal('expected_completion_on'),
                    'completion_deadline_on' => $enrollment->getRawOriginal('completion_deadline_on'),
                    'status' => $enrollment->getRawOriginal('status'),
                    'is_active' => $enrollment->is_active,
                    'initial_payment_required' => false,
                    'initial_payment_recorded' => true,
                ],
                'initial_payment' => [
                    ...$initialPayment['payment'],
                    'enrollment_status' => $initialPayment['enrollment_status'],
                ],
            ],
        ], 201);
    }
}
