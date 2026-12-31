<?php

namespace Tests\Feature\Academy\Certificate;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Certificate\CertificateReissueRequest;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Models\Security\Permission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

class CertificateControlApiTest extends StudentOverviewTestCase
{
    private const ROOT = '/api/v1/certificate-control';

    private Enrollment $enrollment;

    private StudentStageRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-02 12:00:00 UTC'));
        $course = $this->createCourse('CONTROL');
        $batch = $this->createBatch($course, 'CONTROL');
        $this->enrollment = $this->createEnrollment($course, $batch, 'CONTROL');
        $stage = $this->createCourseStage($course, 'CONTROL', 1);
        $stage->update(['requires_exam' => true, 'certificate_enabled' => true]);
        // Passing, not an automatic financial/duration check, admits a row to this workspace.
        $this->record = $this->createStageRecord($this->enrollment, $stage, $batch, 'CONTROL', 'completed');
        $this->createExam($this->record, 'Final', 1, 'appeared', 'passed');
        $this->createCertificateTemplate($course, 'CONTROL');
        $this->createTuition($this->enrollment, 'CONTROL', '10000.00', '1000.00', true);
        $this->actingAs($this->user);
    }

    private function issuePayload(): array
    {
        return ['certificate_number' => 'CONTROL-CERT-001', 'issued_on' => '2025-12-01', 'notes' => 'Staff reviewed the enrollment.'];
    }

    private function issueUrl(?int $recordId = null): string
    {
        return self::ROOT.'/enrollments/'.$this->enrollment->id.'/stages/'.($recordId ?? $this->record->id).'/issue';
    }

    private function deliveryPayload(string $date = '2026-12-01T10:00:00Z'): array
    {
        return ['delivered_at' => $date, 'received_by' => $this->student->full_name, 'delivery_method' => 'in_person', 'delivery_reference' => 'ACK-001'];
    }

    private function issuedCertificate(): Certificate
    {
        $id = $this->postJson($this->issueUrl(), $this->issuePayload())->assertCreated()->assertJsonPath('data.status', 'issued')->json('data.id');

        return Certificate::query()->findOrFail($id);
    }

    private function deliveredCertificate(): Certificate
    {
        $certificate = $this->issuedCertificate();
        // These legacy workflow tests start from a copy already printed at the branch.
        $certificate->update(['printed_at' => '2026-12-01 09:00:00']);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->deliveryPayload())
            ->assertCreated()->assertJsonPath('data.status', 'delivered')->assertJsonCount(1, 'data.deliveries');

        return $certificate->refresh();
    }

    private function application(Certificate $certificate): int
    {
        return $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests', ['reason' => 'Original certificate lost'])
            ->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
    }

    public function test_full_manual_workflow_preserves_the_original_and_does_not_require_paid_tuition(): void
    {
        $certificate = $this->deliveredCertificate();
        $original = $certificate->getAttributes();
        $id = $this->application($certificate);
        $url = self::ROOT.'/reissue-requests/'.$id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.application.status', 'requested')
            ->assertJsonPath('data.context.enrollment_context.financial_summary.outstanding_due', '9000.00');
        $this->postJson($url.'/review')->assertOk()->assertJsonPath('data.status', 'under_review');
        $this->postJson($url.'/decision', ['decision' => 'approved', 'decision_note' => 'Student record reviewed manually.'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson($url.'/reissue', ['reissued_at' => '2026-12-02T12:00:00Z'])->assertOk()
            ->assertJsonPath('data.status', 'issued')->assertJsonPath('data.display_status', 'reissued')
            ->assertJsonPath('data.reissued_by.id', $this->user->id);
        CertificateReissueRequest::query()->findOrFail($id)->update(['printed_at' => '2026-12-02 12:00:00']);
        $this->postJson($url.'/deliver', $this->deliveryPayload('2026-12-02T12:00:00Z'))->assertCreated()
            ->assertJsonPath('data.workflow_status', 'reissue_delivered')->assertJsonCount(2, 'data.deliveries')
            ->assertJsonPath('data.reissue_history.0.status', 'delivered');
        $this->assertSame($original, $certificate->fresh()->getAttributes());
        $this->assertDatabaseCount('certificates', 1);
        $this->assertDatabaseCount('certificate_deliveries', 2);
        $this->assertDatabaseCount('audit_logs', 7);
        $this->assertSame('ongoing', $this->enrollment->fresh()->getRawOriginal('status'));
        $this->assertSame('completed', $this->record->fresh()->getRawOriginal('status'));
        $this->getJson($url)->assertOk()->assertJsonPath('data.application.status', 'delivered');
        $this->assertDatabaseCount('audit_logs', 7);
    }

    public function test_passed_roster_is_paginated_searchable_and_uses_the_latest_attempt(): void
    {
        $failed = $this->record->replicate();
        $nextStage = $this->record->courseStage->replicate();
        $nextStage->fill(['code' => 'CONTROL-SECOND', 'sequence_number' => 2])->save();
        $failed->course_stage_id = $nextStage->id;
        $failed->save();
        $this->createExam($failed, 'Second Final', 1, 'appeared', 'passed');
        $this->getJson(self::ROOT.'/passed-students?per_page=1')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);
        $this->createExam($failed, 'Second Final', 2, 'appeared', 'failed');
        $this->getJson(self::ROOT.'/passed-students?per_page=1&search='.urlencode($this->student->student_code))
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.stage_record_id', $this->record->id);
        $this->getJson(self::ROOT.'/passed-students?search='.$this->student->id)
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.student.id', $this->student->id);
        $this->getJson(self::ROOT.'/passed-students?search='.urlencode($this->student->phone))
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.student.id', $this->student->id);
        $this->getJson(self::ROOT.'/passed-students?search=no-match')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::ROOT.'/passed-students?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_passed_student_is_visible_and_issuable_without_optional_certificate_stage_flag(): void
    {
        $this->record->courseStage->update(['certificate_enabled' => false]);

        $this->getJson(self::ROOT.'/passed-students?search='.urlencode($this->student->student_code))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.student.student_code', $this->student->student_code);

        $this->postJson($this->issueUrl(), $this->issuePayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'issued');
    }

    public function test_review_context_includes_confirmed_payments_other_bills_exam_and_course_dates(): void
    {
        $tuition = $this->enrollment->fresh();
        $this->createTuitionPayment($tuition, 'CONFIRMED', '2000.00');
        $this->createTuitionPayment($tuition, 'PENDING', '3000.00', 'pending');
        $expense = $this->createStudentExpense('REISSUE-REVIEW', $this->enrollment);
        $this->createExpensePayment($expense, 'EXTRA', '100.00');
        $this->getJson(self::ROOT.'/enrollments/'.$this->enrollment->id)->assertOk()
            ->assertJsonPath('data.financial_summary.total_course_fee', '10000.00')
            ->assertJsonPath('data.financial_summary.total_paid', '2100.00')
            ->assertJsonPath('data.financial_summary.outstanding_due', '7400.00')
            ->assertJsonPath('data.financial_summary.other_bills.0.expense_number', $expense->expense_number)
            ->assertJsonPath('data.semesters.0.latest_exam.result_status', 'passed')
            ->assertJsonPath('data.enrollment.starts_on', '2025-02-01')
            ->assertJsonPath('data.enrollment.expected_completion_on', '2026-05-01')
            ->assertJsonPath('data.enrollment.completed_on', null);
    }

    public function test_passed_roster_includes_enrollment_review_context_and_certificate_delivery_history(): void
    {
        $certificate = $this->deliveredCertificate();
        $this->createTuitionPayment($this->enrollment, 'ROSTER-CONTEXT', '1000.00');
        $this->getJson(self::ROOT.'/passed-students?search='.urlencode($this->student->student_code))
            ->assertOk()
            ->assertJsonPath('data.0.enrollment.financial_summary.total_course_fee', '10000.00')
            ->assertJsonPath('data.0.enrollment.financial_summary.total_paid', '1000.00')
            ->assertJsonPath('data.0.enrollment.starts_on', '2025-02-01')
            ->assertJsonPath('data.0.latest_exam.result_status', 'passed')
            ->assertJsonPath('data.0.certificates.0.id', $certificate->id)
            ->assertJsonPath('data.0.certificates.0.deliveries.0.type', 'original')
            ->assertJsonPath('data.0.certificates.0.deliveries.0.delivered_at', '2026-12-01T10:00:00+00:00');
    }

    public function test_issue_requires_a_passed_latest_exam_and_prevents_duplicate_originals(): void
    {
        $this->record->examRecords()->firstOrFail()->update(['result_status' => 'failed']);
        $this->postJson($this->issueUrl(), $this->issuePayload())->assertUnprocessable()->assertJsonValidationErrors('certificate');
        $this->assertDatabaseCount('certificates', 0);
        $this->record->examRecords()->firstOrFail()->update(['result_status' => 'passed']);
        $certificate = $this->issuedCertificate();
        $this->postJson($this->issueUrl(), ['certificate_number' => 'DIFFERENT-NUMBER', 'issued_on' => '2025-12-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('certificate');
        $this->assertDatabaseCount('certificates', 1);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests', ['reason' => 'Lost'])
            ->assertUnprocessable()->assertJsonValidationErrors('certificate');
    }

    public function test_issue_reuses_an_existing_placeholder_without_requiring_template_selection(): void
    {
        $template = $this->enrollment->course->certificateTemplates()->firstOrFail();
        $placeholder = $this->record->certificates()->create([
            'certificate_template_id' => $template->id, 'recipient_name' => $this->student->full_name,
            'course_title' => $this->enrollment->course->name, 'status' => 'not_eligible',
        ]);
        $this->assertSame($placeholder->id, $this->issuedCertificate()->id);
        $this->assertDatabaseCount('certificates', 1);
    }

    public function test_certificate_can_be_issued_without_an_active_template(): void
    {
        $this->enrollment->course->certificateTemplates()->update(['is_active' => false]);

        $certificate = $this->issuedCertificate();

        $this->assertNull($certificate->certificate_template_id);
        $this->assertSame('issued', $certificate->getRawOriginal('status'));
    }

    public function test_duplicate_original_delivery_and_open_applications_are_rejected(): void
    {
        $certificate = $this->deliveredCertificate();
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->deliveryPayload())->assertUnprocessable();
        $this->application($certificate);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests', ['reason' => 'Repeated application'])
            ->assertUnprocessable()->assertJsonValidationErrors('reissue_request');
        $this->assertDatabaseCount('certificate_reissue_requests', 1);
        $this->assertDatabaseCount('certificate_deliveries', 1);
    }

    public function test_reissue_and_delivery_cannot_skip_approval_or_issue_steps(): void
    {
        $id = $this->application($this->deliveredCertificate());
        $url = self::ROOT.'/reissue-requests/'.$id;
        $this->postJson($url.'/reissue', ['reissued_at' => '2026-12-02T12:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson($url.'/deliver', $this->deliveryPayload())->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk();
        $this->postJson($url.'/deliver', $this->deliveryPayload())->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson($url.'/decision', ['decision' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('approved', CertificateReissueRequest::query()->findOrFail($id)->getRawOriginal('status'));
    }

    public function test_rejected_application_is_preserved_and_a_new_application_can_be_submitted(): void
    {
        $certificate = $this->deliveredCertificate();
        $id = $this->application($certificate);
        $this->postJson(self::ROOT.'/reissue-requests/'.$id.'/decision', ['decision' => 'rejected', 'decision_note' => 'Record needs clarification.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->application($certificate);
        $this->assertDatabaseCount('certificate_reissue_requests', 2);
    }

    public function test_chronology_checks_rollback_failed_actions_and_actor_fields_are_server_owned(): void
    {
        $certificate = $this->issuedCertificate();
        $certificate->update(['printed_at' => '2026-12-01 09:00:00']);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->deliveryPayload('2025-11-30T10:00:00Z'))
            ->assertUnprocessable()->assertJsonValidationErrors('delivered_at');
        $this->assertDatabaseCount('certificate_deliveries', 0);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', [...$this->deliveryPayload(), 'delivered_by' => 99999])
            ->assertCreated()->assertJsonPath('data.deliveries.0.delivered_by.id', $this->user->id);
        $id = $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests', [
            'reason' => 'Lost', 'requested_by' => 99999, 'status' => 'approved',
        ])->assertCreated()->assertJsonPath('data.requested_by.id', $this->user->id)->assertJsonPath('data.status', 'requested')->json('data.id');
        $this->postJson(self::ROOT.'/reissue-requests/'.$id.'/decision', ['decision' => 'approved'])->assertOk();
        $this->postJson(self::ROOT.'/reissue-requests/'.$id.'/reissue', ['reissued_at' => '2026-12-01T12:00:00Z'])
            ->assertUnprocessable()->assertJsonValidationErrors('reissued_at');
        $this->assertSame('approved', CertificateReissueRequest::query()->findOrFail($id)->getRawOriginal('status'));
    }

    public function test_authentication_branch_scope_and_nested_enrollment_ownership_are_enforced(): void
    {
        $certificate = $this->deliveredCertificate();
        $requestId = $this->application($certificate);
        auth()->logout();
        $this->getJson(self::ROOT.'/passed-students')->assertUnauthorized();
        $this->postJson($this->issueUrl(), $this->issuePayload())->assertUnauthorized();
        $legacyIssue = '/api/v1/enrollments/'.$this->enrollment->id.'/stages/'.$this->record->id.'/certificates';
        $this->postJson($legacyIssue, $this->issuePayload())->assertUnauthorized();
        $otherBranch = $this->branch->replicate();
        $otherBranch->code = 'CONTROL-OTHER-BRANCH';
        $otherBranch->save();
        $this->user->update(['is_super_admin' => false, 'branch_id' => $otherBranch->id]);
        $this->user->branches()->sync([$otherBranch->id]);
        $permissionIds = collect([
            'academy.certificates.view',
            'academy.certificates.issue',
            'academy.certificate_reissues.view',
            'academy.certificate_reissues.decide',
        ])
            ->map(fn (string $name): int => (int) Permission::query()->firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['label' => $name, 'description' => $name],
            )->id);
        $this->user->permissions()->syncWithoutDetaching($permissionIds);
        $this->actingAs($this->user);
        $this->getJson(self::ROOT.'/passed-students')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::ROOT.'/enrollments/'.$this->enrollment->id)->assertNotFound();
        $this->getJson(self::ROOT.'/certificates/'.$certificate->id)->assertNotFound();
        $this->getJson(self::ROOT.'/reissue-requests/'.$requestId)->assertNotFound();
        $this->postJson($this->issueUrl(), $this->issuePayload())->assertNotFound();
        $this->postJson($legacyIssue, $this->issuePayload())->assertNotFound();
        $this->postJson(self::ROOT.'/reissue-requests/'.$requestId.'/decision', ['decision' => 'approved'])->assertNotFound();
        $this->user->update(['is_super_admin' => true]);
        $this->getJson(self::ROOT.'/passed-students')->assertOk()->assertJsonPath('meta.total', 1);
        $otherEnrollment = $this->createEnrollment($this->enrollment->course, $this->enrollment->batch, 'UNRELATED');
        $this->postJson(self::ROOT.'/enrollments/'.$otherEnrollment->id.'/stages/'.$this->record->id.'/issue', $this->issuePayload())->assertNotFound();
    }

    public function test_multiple_reissues_keep_every_delivery_and_reject_duplicate_delivery_submissions(): void
    {
        $certificate = $this->deliveredCertificate();
        $original = $certificate->getAttributes();
        foreach ([1, 2] as $round) {
            $id = $this->application($certificate);
            $url = self::ROOT.'/reissue-requests/'.$id;
            $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk();
            $this->postJson($url.'/reissue', ['reissued_at' => '2026-12-02T12:00:00Z'])->assertOk();
            CertificateReissueRequest::query()->findOrFail($id)->update(['printed_at' => '2026-12-02 12:00:00']);
            $this->postJson($url.'/deliver', $this->deliveryPayload('2026-12-02T12:00:00Z'))->assertCreated()->assertJsonCount($round + 1, 'data.deliveries');
            $this->postJson($url.'/deliver', $this->deliveryPayload('2026-12-02T12:00:00Z'))->assertUnprocessable();
            $this->assertDatabaseCount('certificate_deliveries', $round + 1);
        }
        $this->assertDatabaseCount('certificates', 1);
        $this->assertDatabaseCount('certificate_reissue_requests', 2);
        $this->assertSame($original, $certificate->fresh()->getAttributes());
        $this->getJson(self::ROOT.'/passed-students')->assertOk()->assertJsonPath('data.0.certificates.0.workflow_status', 'reissue_delivered');
    }

    public function test_legacy_original_delivery_remains_visible_when_reissue_delivery_is_recorded(): void
    {
        $certificate = $this->createCertificate($this->enrollment, $this->enrollment->course->certificateTemplates()->firstOrFail(), 'LEGACY', 'delivered');
        $original = $certificate->fresh()->getAttributes();
        $this->getJson(self::ROOT.'/certificates/'.$certificate->id)->assertOk()
            ->assertJsonPath('data.certificate.deliveries.0.legacy_record', true)
            ->assertJsonPath('data.certificate.deliveries.0.type', 'original');
        $id = $this->application($certificate);
        $url = self::ROOT.'/reissue-requests/'.$id;
        $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk();
        $this->postJson($url.'/reissue', ['reissued_at' => '2026-12-02T12:00:00Z'])->assertOk();
        CertificateReissueRequest::query()->findOrFail($id)->update(['printed_at' => '2026-12-02 12:00:00']);
        $this->postJson($url.'/deliver', $this->deliveryPayload('2026-12-02T12:00:00Z'))->assertCreated()
            ->assertJsonCount(2, 'data.deliveries')->assertJsonPath('data.deliveries.0.legacy_record', true);
        $this->assertSame($original, $certificate->fresh()->getAttributes());
        $this->assertDatabaseCount('certificate_deliveries', 1);
    }

    public function test_unique_certificate_numbers_are_enforced_and_optional_stage_flag_does_not_block_issue(): void
    {
        $this->issuedCertificate();
        $stage = $this->record->courseStage->replicate();
        $stage->fill(['code' => 'CONTROL-UNIQUE-STAGE', 'sequence_number' => 2])->save();
        $record = $this->createStageRecord($this->enrollment, $stage, $this->enrollment->batch, 'UNIQUE', 'ongoing');
        $this->createExam($record, 'Second Final', 1, 'appeared', 'passed');
        $this->postJson($this->issueUrl($record->id), $this->issuePayload())->assertUnprocessable()->assertJsonValidationErrors('certificate_number');
        $stage->update(['certificate_enabled' => false]);
        $this->postJson($this->issueUrl($record->id), [...$this->issuePayload(), 'certificate_number' => 'UNIQUE-OTHER'])
            ->assertCreated()->assertJsonPath('data.status', 'issued');
        $this->assertDatabaseCount('certificates', 2);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_input_validation_and_certificate_issue_chronology_prevent_partial_writes(): void
    {
        $this->postJson($this->issueUrl(), [])->assertUnprocessable()->assertJsonValidationErrors(['certificate_number', 'issued_on']);
        $this->postJson($this->issueUrl(), [...$this->issuePayload(), 'issued_on' => '2025-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('issued_on');
        $this->postJson($this->issueUrl(), [...$this->issuePayload(), 'issued_on' => '2099-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('issued_on');
        $this->assertDatabaseCount('certificates', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_reissue_metadata_migration_is_reversible_and_preserves_applications(): void
    {
        $id = $this->application($this->deliveredCertificate());
        $migration = require database_path('migrations/2026_12_02_000001_add_certificate_reissue_issue_details.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('certificate_reissue_requests', 'reissued_at'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('certificate_reissue_requests', 'reissued_by'));
        $this->assertDatabaseHas('certificate_reissue_requests', ['id' => $id, 'status' => 'requested']);
    }
}
