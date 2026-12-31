<?php

namespace Tests\Feature\Academy\Certificate;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Models\Security\AuditLog;
use App\Models\Security\Permission;
use App\Modules\Academy\Certificate\Services\CertificatePdfConverter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

class CertificateRegistryTest extends StudentOverviewTestCase
{
    private const ROOT = '/api/v1/certificate-control';

    private Enrollment $enrollment;

    private StudentStageRecord $stage;

    private array $templates = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 28)->setTime(12, 0));
        Storage::fake('local');
        $course = $this->createCourse('REGISTRY');
        $batch = $this->createBatch($course, 'REGISTRY');
        $this->enrollment = $this->createEnrollment($course, $batch, 'REGISTRY');
        $courseStage = $this->createCourseStage($course, 'REGISTRY', 1);
        $courseStage->update(['requires_exam' => true]);
        $this->stage = $this->createStageRecord($this->enrollment, $courseStage, $batch, 'REGISTRY', 'completed');
        $this->createExam($this->stage, 'Final', 1, 'appeared', 'passed');
        foreach (['academic', 'testimony', 'transcript'] as $type) {
            $template = $this->createCertificateTemplate($course, 'REGISTRY-'.$type);
            $template->update(['document_type' => $type, 'category' => $type === 'academic' ? 'academic' : 'extended',
                'template_file_path' => 'certificates/templates/'.$type.'.docx']);
            Storage::disk('local')->put($template->template_file_path, '');
            $word = new PhpWord;
            $word->addSection()->addText($type.' {student_name} {enrollment_id}');
            IOFactory::createWriter($word, 'Word2007')->save(Storage::disk('local')->path($template->template_file_path));
            $this->templates[$type] = $template;
        }
        $this->mock(CertificatePdfConverter::class, function (MockInterface $mock): void {
            $mock->shouldReceive('convert')->andReturnUsing(function (string $path): string {
                $pdf = dirname($path).'/document.pdf';
                file_put_contents($pdf, "%PDF-1.4\nregistry document");

                return $pdf;
            });
        });
        $this->actingAs($this->user);
    }

    private function issue(string $type, ?Enrollment $wholeEnrollment = null): Certificate
    {
        $url = $wholeEnrollment ? '/enrollments/'.$wholeEnrollment->id.'/issue' : '/enrollments/'.$this->enrollment->id.'/stages/'.$this->stage->id.'/issue';
        $id = $this->postJson(self::ROOT.$url, ['document_type' => $type, 'template_id' => $this->templates[$type]->id,
            'certificate_number' => strtoupper($type).'-'.($wholeEnrollment?->id ?? $this->stage->id), 'issued_on' => '2026-12-28',
        ])->assertCreated()->json('data.id');

        return Certificate::query()->findOrFail($id);
    }

    private function generate(string $type, ?int $reissue = null): array
    {
        return $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents', [
            'stage_record_id' => $this->stage->id, 'documents' => [['document_type' => $type, 'template_id' => $this->templates[$type]->id, 'reissue_request_id' => $reissue]],
        ])->assertCreated()->json('data.documents.0');
    }

    private function delivery(): array
    {
        return ['delivered_at' => now()->toIso8601String(), 'received_by' => $this->student->full_name, 'delivery_method' => 'in_person'];
    }

    private function deliver(Certificate $certificate, array $artifact): void
    {
        $this->postJson($artifact['print_url'])->assertOk();
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->delivery())->assertCreated();
    }

    public function test_page_receives_three_independent_datasets_and_issuance_preserves_the_passed_roster(): void
    {
        $this->getJson(self::ROOT.'/passed-students')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 0);
        $certificate = $this->issue('academic');
        $this->getJson(self::ROOT.'/passed-students')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.certificate_id', $certificate->id)->assertJsonPath('data.0.status', 'issued');
        $this->get('/academy/certificates')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('academy/certificate/index')->has('passed.data', 1)->has('ready.data', 1)->has('delivered.data', 0)
            ->where('counts.ready', 1)->where('counts.delivered', 0)->has('filterOptions.courses')->has('documentTypes.academic')->has('permissions'));
    }

    public function test_registry_is_per_type_paginated_searchable_and_includes_whole_enrollment_certificates(): void
    {
        $academic = $this->issue('academic');
        $testimony = $this->issue('testimony');
        $other = $this->createEnrollment($this->enrollment->course, $this->enrollment->batch, 'REGISTRY-WHOLE');
        $other->update(['status' => 'completed', 'completed_on' => '2026-12-28']);
        $whole = $this->issue('transcript', $other);
        $first = $this->getJson(self::ROOT.'/ready-for-print?per_page=1')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 3)->json('data.0.key');
        $second = $this->getJson(self::ROOT.'/ready-for-print?per_page=1&page=2')->assertOk()->json('data.0.key');
        $this->assertNotSame($first, $second);
        $this->getJson(self::ROOT.'/ready-for-print?document_type=testimony')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.certificate_id', $testimony->id)->assertJsonPath('counts.ready', 3);
        $this->getJson(self::ROOT.'/ready-for-print?search='.$other->enrollment_code)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.certificate_id', $whole->id)->assertJsonPath('data.0.stage_record_id', null);
        $this->getJson(self::ROOT.'/ready-for-print?search='.$academic->certificate_number)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.certificate_id', $academic->id);
        $this->getJson(self::ROOT.'/passed-students?page=99')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson(self::ROOT.'/ready-for-print?document_type=invalid')->assertUnprocessable();
    }

    public function test_inertia_page_preserves_independent_requested_pages(): void
    {
        $this->issue('academic');
        $this->issue('testimony');
        $semester = $this->createCourseStage($this->enrollment->course, 'REGISTRY-NEXT', 2);
        $semester->update(['requires_exam' => true]);
        $record = $this->createStageRecord($this->enrollment, $semester, $this->enrollment->batch, 'REGISTRY-NEXT', 'completed');
        $this->createExam($record, 'Next Final', 1, 'appeared', 'passed');
        $this->get('/academy/certificates?passed_page=2&ready_page=2&per_page=1')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('passed.meta.current_page', 2)->where('ready.meta.current_page', 2)
            ->has('passed.data', 1)->has('ready.data', 1)->where('counts.ready', 2));
    }

    public function test_only_delivery_moves_a_type_and_only_issued_reissue_moves_it_back(): void
    {
        $academic = $this->issue('academic');
        $testimony = $this->issue('testimony');
        $original = $this->generate('academic');
        $this->getJson($original['pdf_url'])->assertOk();
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 2);
        $this->postJson($original['print_url'])->assertOk();
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('counts.delivered', 0);
        $this->postJson(self::ROOT.'/certificates/'.$academic->id.'/deliver', $this->delivery())->assertCreated();
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.certificate_id', $academic->id);
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.certificate_id', $testimony->id);
        $originalAttributes = $academic->fresh()->getAttributes();
        $application = $this->postJson(self::ROOT.'/certificates/'.$academic->id.'/reissue-requests', ['reason' => 'Replacement'])->assertCreated()->json('data.id');
        $url = self::ROOT.'/reissue-requests/'.$application;
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk();
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson($url.'/reissue', ['reissued_at' => now()->toIso8601String()])->assertOk();
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::ROOT.'/ready-for-print?document_type=academic')->assertOk()->assertJsonPath('data.0.cycle', 'reissue')->assertJsonPath('data.0.reissue_request_id', $application);
        $replacement = $this->generate('academic', $application);
        $this->postJson($replacement['print_url'])->assertOk();
        $this->postJson($url.'/deliver', $this->delivery())->assertCreated();
        $this->postJson($url.'/deliver', $this->delivery())->assertUnprocessable();
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.cycle', 'reissue')->assertJsonCount(2, 'data.0.certificate.deliveries')->assertJsonCount(2, 'data.0.history_documents');
        $this->assertSame($originalAttributes, $academic->fresh()->getAttributes());
        $this->assertTrue(Storage::disk('local')->exists('certificates/generated/'.$original['generation_id'].'/document.pdf'));
    }

    public function test_delivered_archive_is_read_only_survives_template_deactivation_and_rejects_other_owners(): void
    {
        $academic = $this->issue('academic');
        $testimony = $this->issue('testimony');
        $document = $this->generate('academic');
        $this->deliver($academic, $document);
        $row = $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->json('data.0');
        $this->assertTrue($row['document']['historical']);
        $this->assertFalse($row['document']['can_print']);
        $this->templates['academic']->update(['is_active' => false]);
        Storage::disk('local')->delete($this->templates['academic']->template_file_path);
        $before = $academic->fresh()->getAttributes();
        $auditCount = AuditLog::count();
        $this->getJson($row['document']['preview_url'])->assertOk()->assertJsonPath('data.can_print', false);
        $this->get($row['document']['pdf_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson(self::ROOT.'/certificates/'.$testimony->id.'/documents/'.$document['generation_id'].'/history-preview')->assertNotFound();
        $this->assertSame($before, $academic->fresh()->getAttributes());
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_registry_and_history_enforce_view_permission_and_branch_access(): void
    {
        $certificate = $this->issue('academic');
        $document = $this->generate('academic');
        $this->deliver($certificate, $document);
        $archive = $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->json('data.0.document');
        $this->user->update(['is_super_admin' => false, 'branch_id' => $this->branch->id]);
        $this->user->branches()->sync([$this->branch->id]);
        $this->user->permissions()->detach();
        $this->getJson(self::ROOT.'/ready-for-print')->assertForbidden();
        $view = Permission::query()->firstOrCreate(['name' => 'academy.certificates.view', 'guard_name' => 'web'], ['label' => 'View certificates']);
        $this->user->permissions()->sync([$view->id]);
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($archive['preview_url'])->assertOk();
        $this->postJson($document['print_url'])->assertForbidden();
        $otherBranch = $this->branch->replicate();
        $otherBranch->code = 'REGISTRY-OTHER';
        $otherBranch->save();
        $this->user->branches()->sync([$otherBranch->id]);
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($archive['preview_url'])->assertNotFound();
    }

    public function test_missing_template_keeps_the_issued_record_visible_and_disables_generation_actions(): void
    {
        $certificate = $this->issue('testimony');
        Storage::disk('local')->delete($this->templates['testimony']->template_file_path);
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.certificate_id', $certificate->id)->assertJsonPath('data.0.selected_template_id', null)
            ->assertJsonPath('data.0.available_actions.preview', false)->assertJsonPath('data.0.available_actions.print', false)
            ->assertJsonPath('data.0.available_actions.download', false)->assertJsonPath('data.0.available_actions.deliver', false);
    }

    public function test_a_later_application_preserves_the_last_completed_reissue_in_delivered(): void
    {
        $certificate = $this->issue('academic');
        $this->deliver($certificate, $this->generate('academic'));
        $first = $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests', ['reason' => 'First replacement'])->assertCreated()->json('data.id');
        $url = self::ROOT.'/reissue-requests/'.$first;
        $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk();
        $this->postJson($url.'/reissue', ['reissued_at' => now()->toIso8601String()])->assertOk();
        $document = $this->generate('academic', $first);
        $this->postJson($document['print_url'])->assertOk();
        $this->postJson($url.'/deliver', $this->delivery())->assertCreated();
        $second = $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests', ['reason' => 'Another replacement'])->assertCreated()->json('data.id');
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reissue_request_id', $first)->assertJsonPath('data.0.reissue.id', $second)
            ->assertJsonPath('data.0.document.generation_id', $document['generation_id']);
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_competing_stale_delivery_and_reissue_submissions_cannot_duplicate_transitions(): void
    {
        $certificate = $this->issue('academic');
        $document = $this->generate('academic');
        $this->postJson($document['print_url'])->assertOk();
        $delivery = $this->delivery();
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('data.0.available_actions.deliver', true);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $delivery)->assertCreated();
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $delivery)->assertUnprocessable();
        $url = self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests';
        $this->postJson($url, ['reason' => 'Replacement'])->assertCreated();
        $this->postJson($url, ['reason' => 'Stale duplicate'])->assertUnprocessable();
        $this->assertDatabaseCount('certificate_deliveries', 1);
        $this->assertDatabaseCount('certificate_reissue_requests', 1);
        $this->getJson(self::ROOT.'/ready-for-print')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::ROOT.'/delivered-certificates')->assertOk()->assertJsonPath('meta.total', 1);
    }
}
