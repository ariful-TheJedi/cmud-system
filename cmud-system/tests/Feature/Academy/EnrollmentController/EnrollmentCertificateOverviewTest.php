<?php

namespace Tests\Feature\Academy\EnrollmentController;

use App\Models\Academy\Certificate\CertificateReissueRequest;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

class EnrollmentCertificateOverviewTest extends StudentOverviewTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user);
    }

    public function test_certificate_eligibility_requires_completed_academic_progress(): void
    {
        $course = $this->createCourse('CERTIFICATE-ELIGIBILITY');
        $batch = $this->createBatch($course, 'CERTIFICATE-ELIGIBILITY');
        $enrollment = $this->createEnrollment($course, $batch, 'CERTIFICATE-ELIGIBILITY');
        $stage = $this->createCourseStage($course, 'CERTIFICATE-ELIGIBILITY', 1);
        $stageRecord = $this->createStageRecord($enrollment, $stage, $batch, 'Required stage', 'pending');

        $this->getJson('/api/v1/enrollments/'.$enrollment->id.'/certificate-eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', false)
            ->assertJsonPath('data.status', 'not_eligible')
            ->assertJsonPath('data.outstanding_requirements.0', 'Stage '.$stage->name.' is not completed.')
            ->assertJsonPath(
                'data.outstanding_requirements.1',
                'The enrollment must be completed before a certificate can be issued.',
            );

        $stageRecord->update(['status' => 'completed', 'completed_on' => '2025-08-01']);
        $enrollment->update(['status' => 'completed']);

        $this->getJson('/api/v1/enrollments/'.$enrollment->id.'/certificate-eligibility')
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.status', 'eligible')
            ->assertJsonCount(0, 'data.outstanding_requirements');
    }

    public function test_certificate_endpoints_return_multiple_independent_statuses_and_reissue_history(): void
    {
        $course = $this->createCourse('CERTIFICATE-A');
        $batch = $this->createBatch($course, 'CERTIFICATE-A');
        $enrollment = $this->createEnrollment($course, $batch, 'CERTIFICATE-A');
        $template = $this->createCertificateTemplate($course, 'CERTIFICATE-A');
        $replacementTemplate = $this->createCertificateTemplate($course, 'CERTIFICATE-A-REPLACEMENT');
        $pendingTemplate = $this->createCertificateTemplate($course, 'CERTIFICATE-A-PENDING');
        $deliveredTemplate = $this->createCertificateTemplate($course, 'CERTIFICATE-A-DELIVERED');
        $original = $this->createCertificate($enrollment, $template, 'ORIGINAL', 'issued');
        $replacement = $this->createCertificate($enrollment, $replacementTemplate, 'REPLACEMENT', 'processing');
        $this->createCertificate($enrollment, $pendingTemplate, 'PENDING', 'pending');
        $delivered = $this->createCertificate($enrollment, $deliveredTemplate, 'DELIVERED', 'delivered');
        $delivered->update([
            'printed_at' => '2025-10-01 10:00:00',
            'received_by' => 'Overview Test Student',
            'delivery_method' => 'in_person',
            'delivery_reference' => 'RECEIPT-CERT-01',
        ]);
        CertificateReissueRequest::query()->create([
            'original_certificate_id' => $original->id,
            'replacement_certificate_id' => $replacement->id,
            'requested_by' => $this->user->id,
            'reason' => 'Original certificate was damaged.',
            'requested_at' => '2025-11-01 10:00:00',
            'decision_at' => '2025-11-02 10:00:00',
            'status' => 'processing',
            'decision_note' => 'Replacement is being prepared.',
        ]);

        $this->getJson('/api/v1/enrollments/'.$enrollment->id.'/certificates')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.name', $template->name)
            ->assertJsonPath('data.0.status', 'issued')
            ->assertJsonPath('data.0.reissue_history.0.replacement_certificate.certificate_number', $replacement->certificate_number)
            ->assertJsonPath('data.3.status', 'delivered')
            ->assertJsonPath('data.3.received_by', 'Overview Test Student')
            ->assertJsonPath('data.3.delivery_method', 'in_person')
            ->assertJsonPath('data.3.delivery_reference', 'RECEIPT-CERT-01')
            ->assertJsonPath('data.3.printed_at', '2025-10-01T10:00:00+00:00')
            ->assertJsonPath('data.3.delivered_at', '2025-10-02T12:00:00+00:00');

        $this->getJson('/api/v1/students/'.$this->student->student_code.'/certificates')
            ->assertOk()
            ->assertJsonPath('data.0.enrollment.enrollment_code', $enrollment->enrollment_code);

        $this->getJson('/api/v1/certificates/'.$original->id)
            ->assertOk()
            ->assertJsonPath('data.certificate_number', $original->certificate_number)
            ->assertJsonPath('data.reissue_history.0.status', 'processing');
    }

    public function test_configured_semester_certificate_is_eligible_and_issued_for_its_enrollment(): void
    {
        $course = $this->createCourse('SEMESTER-CERTIFICATE');
        $batch = $this->createBatch($course, 'SEMESTER-CERTIFICATE');
        $enrollment = $this->createEnrollment($course, $batch, 'SEMESTER-CERTIFICATE');
        $semester = $this->createCourseStage($course, 'SEMESTER-CERTIFICATE', 1);
        $optionalSemester = $this->createCourseStage($course, 'OPTIONAL-SEMESTER-CERTIFICATE', 2);
        $semester->update(['requires_exam' => true, 'certificate_enabled' => true]);
        $stageRecord = $this->createStageRecord($enrollment, $semester, $batch, 'Certificate semester', 'completed');
        $optionalStageRecord = $this->createStageRecord($enrollment, $optionalSemester, $batch, 'No certificate configured', 'completed');
        $this->createExam($stageRecord, 'Semester Final', 1, 'appeared', 'passed');
        $template = $this->createCertificateTemplate($course, 'SEMESTER-CERTIFICATE');

        $this->getJson('/api/v1/enrollments/'.$enrollment->id.'/stage-certificates/eligibility')
            ->assertOk()
            ->assertJsonPath('data.enrollment.id', $enrollment->id)
            ->assertJsonPath('data.enrollment.enrollment_code', $enrollment->enrollment_code)
            ->assertJsonPath('data.semesters.0.certificate_required', true)
            ->assertJsonPath('data.semesters.0.eligible', true)
            ->assertJsonPath('data.semesters.1.course_stage_id', $optionalSemester->id)
            ->assertJsonPath('data.semesters.1.status', 'not_required');

        $issued = $this->postJson('/api/v1/enrollments/'.$enrollment->id.'/stages/'.$stageRecord->id.'/certificates', [
            'certificate_number' => 'CERT-SEMESTER-ISSUE-001',
            'issued_on' => '2025-10-01',
        ])->assertCreated()
            ->assertJsonPath('data.enrollment.id', $enrollment->id)
            ->assertJsonPath('data.semester.course_stage_id', $semester->id)
            ->assertJsonPath('data.semester.name', $semester->name)
            ->assertJsonPath('data.certificate.certificate_number', 'CERT-SEMESTER-ISSUE-001')
            ->assertJsonPath('data.certificate.status', 'issued');

        $certificateId = (int) $issued->json('data.certificate.id');
        $this->assertDatabaseHas('certificates', [
            'id' => $certificateId,
            'enrollment_id' => null,
            'student_stage_record_id' => $stageRecord->id,
            'certificate_template_id' => $template->id,
        ]);
        expect($enrollment->stageCertificates()->count())->toBe(1);

        $this->getJson('/api/v1/enrollments/'.$enrollment->id.'/certificates')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.enrollment.id', $enrollment->id)
            ->assertJsonPath('data.0.semester.name', $semester->name);

        $this->getJson('/api/v1/students/'.$this->student->student_code.'/certificates')
            ->assertOk()
            ->assertJsonPath('data.0.semester.name', $semester->name);

        $this->postJson('/api/v1/enrollments/'.$enrollment->id.'/stages/'.$stageRecord->id.'/certificates')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificate');

        $this->postJson('/api/v1/enrollments/'.$enrollment->id.'/stages/'.$optionalStageRecord->id.'/certificates')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificate');
    }

    public function test_eligible_semester_certificate_placeholder_advances_to_issued(): void
    {
        $course = $this->createCourse('SEMESTER-CERTIFICATE-PLACEHOLDER');
        $batch = $this->createBatch($course, 'SEMESTER-CERTIFICATE-PLACEHOLDER');
        $enrollment = $this->createEnrollment($course, $batch, 'SEMESTER-CERTIFICATE-PLACEHOLDER');
        $semester = $this->createCourseStage($course, 'SEMESTER-CERTIFICATE-PLACEHOLDER', 1);
        $semester->update(['requires_exam' => true, 'certificate_enabled' => true]);
        $stageRecord = $this->createStageRecord($enrollment, $semester, $batch, 'Placeholder semester', 'completed');
        $this->createExam($stageRecord, 'Semester Final', 1, 'appeared', 'passed');
        $template = $this->createCertificateTemplate($course, 'SEMESTER-CERTIFICATE-PLACEHOLDER');
        $placeholder = $stageRecord->certificates()->create([
            'certificate_template_id' => $template->id,
            'recipient_name' => $this->student->full_name,
            'course_title' => $course->name,
            'status' => 'not_eligible',
        ]);

        $this->postJson('/api/v1/enrollments/'.$enrollment->id.'/stages/'.$stageRecord->id.'/certificates', [
            'issued_on' => '2025-10-02',
        ])->assertCreated()
            ->assertJsonPath('data.certificate.id', $placeholder->id)
            ->assertJsonPath('data.certificate.status', 'issued')
            ->assertJsonPath('data.certificate.certificate_number', fn ($number) => is_string($number) && str_starts_with($number, 'CERT-'.$enrollment->id.'-S01-'));

        $this->assertDatabaseCount('certificates', 1);
    }
}
