<?php

namespace Tests\Feature\Academy\Certificate;

use App\Models\Academy\Certificate\Certificate;
use App\Models\Academy\Enrollment;
use App\Models\Academy\StudentStageRecord;
use App\Modules\Academy\Certificate\Services\CertificatePdfConverter;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

class CertificateTypeLifecycleTest extends StudentOverviewTestCase
{
    private const ROOT = '/api/v1/certificate-control';

    private Enrollment $enrollment;

    private StudentStageRecord $stage;

    private array $templates = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 27)->setTime(12, 0));
        Storage::fake('local');
        $course = $this->createCourse('TYPE-LIFECYCLE');
        $batch = $this->createBatch($course, 'TYPE-LIFECYCLE');
        $this->enrollment = $this->createEnrollment($course, $batch, 'TYPE-LIFECYCLE');
        $courseStage = $this->createCourseStage($course, 'TYPE-LIFECYCLE', 1);
        $this->stage = $this->createStageRecord($this->enrollment, $courseStage, $batch, 'TYPE-LIFECYCLE', 'ongoing');
        $this->createExam($this->stage, 'Final', 1, 'appeared', 'passed');
        foreach (['academic', 'transcript', 'testimony'] as $type) {
            $template = $this->createCertificateTemplate($course, 'TYPE-'.$type);
            $template->update(['document_type' => $type, 'category' => $type === 'academic' ? 'academic' : 'extended', 'is_default' => false, 'template_file_path' => 'certificates/'.$type.'.docx']);
            // Use an actual Word template; PDF conversion is isolated from lifecycle tests.
            $word = new PhpWord;
            $word->addSection()->addText('TYPE-TEMPLATE '.$type.' ID: {student_id} Name: {student_name} Completion: {completed_on} Note: {custom_note}');
            Storage::disk('local')->put($template->template_file_path, '');
            IOFactory::createWriter($word, 'Word2007')->save(Storage::disk('local')->path($template->template_file_path));
            $template->update(['placeholders' => [['key' => 'completed_on', 'label' => 'Complete on', 'value_source' => 'completed_on', 'required' => true]]]);
            $this->templates[$type] = $template;
        }
        $this->mock(CertificatePdfConverter::class, function (MockInterface $mock): void {
            $mock->shouldReceive('convert')->andReturnUsing(function (string $path): string {
                $pdf = dirname($path).'/document.pdf';
                file_put_contents($pdf, "%PDF-1.4\nLifecycle test PDF");

                return $pdf;
            });
        });
        $this->actingAs($this->user);
    }

    private function issue(string $type, bool $wholeEnrollment = false): Certificate
    {
        $url = self::ROOT.'/enrollments/'.$this->enrollment->id.($wholeEnrollment ? '' : '/stages/'.$this->stage->id).'/issue';
        $id = $this->postJson($url, [
            'document_type' => $type, 'template_id' => $this->templates[$type]->id,
            'certificate_number' => 'TYPE-'.strtoupper($type), 'issued_on' => '2026-12-27',
        ])->assertCreated()->json('data.id');

        return Certificate::query()->findOrFail($id);
    }

    private function generate(string $type, ?int $reissue = null, bool $wholeEnrollment = false): array
    {
        return $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents', [
            'stage_record_id' => $wholeEnrollment ? null : $this->stage->id,
            'documents' => [['document_type' => $type, 'template_id' => $this->templates[$type]->id, 'reissue_request_id' => $reissue]],
        ])->assertCreated()->json('data.documents.0');
    }

    private function delivery(): array
    {
        return ['delivered_at' => now()->toIso8601String(), 'received_by' => $this->student->full_name, 'delivery_method' => 'in_person'];
    }

    private function printDocument(array $artifact): void
    {
        $this->postJson($artifact['print_url'])->assertOk();
    }

    public function test_each_type_has_an_independent_issue_print_delivery_and_reissue_cycle(): void
    {
        $academic = $this->issue('academic');
        $transcript = $this->issue('transcript');
        $academicDocument = $this->generate('academic');
        $transcriptDocument = $this->generate('transcript');
        $this->postJson(self::ROOT.'/certificates/'.$academic->id.'/deliver', $this->delivery())->assertUnprocessable();
        $this->assertNull($academic->fresh()->printed_at);
        $this->printDocument($academicDocument);
        $firstPrint = $academic->fresh()->getRawOriginal('printed_at');
        $this->travel(1)->seconds();
        $this->printDocument($academicDocument);
        $this->assertSame($firstPrint, $academic->fresh()->getRawOriginal('printed_at'));
        $this->assertNull($transcript->fresh()->printed_at);
        $this->postJson(self::ROOT.'/certificates/'.$academic->id.'/deliver', $this->delivery())->assertCreated();
        $this->postJson($academicDocument['print_url'])->assertUnprocessable();
        $this->getJson($academicDocument['pdf_url'])->assertUnprocessable();
        $this->assertSame('issued', $transcript->fresh()->getRawOriginal('status'));
        $this->postJson(self::ROOT.'/certificates/'.$transcript->id.'/deliver', $this->delivery())->assertUnprocessable();
        $this->printDocument($transcriptDocument);
        $this->postJson(self::ROOT.'/certificates/'.$transcript->id.'/deliver', $this->delivery())->assertCreated();
        // A third type can still receive its first issuance after other types were delivered.
        $this->issue('testimony');
        $original = $academic->fresh()->getAttributes();
        for ($round = 1; $round <= 2; $round++) {
            $id = $this->postJson(self::ROOT.'/certificates/'.$academic->id.'/reissue-requests', ['reason' => 'Replacement '.$round])->assertCreated()->json('data.id');
            $url = self::ROOT.'/reissue-requests/'.$id;
            $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk();
            $this->postJson($url.'/reissue', ['reissued_at' => now()->toIso8601String()])->assertOk();
            $this->postJson($url.'/deliver', $this->delivery())->assertUnprocessable();
            $replacement = $this->generate('academic', $id);
            $this->getJson($replacement['pdf_url'])->assertOk();
            $this->postJson($url.'/deliver', $this->delivery())->assertUnprocessable();
            $this->printDocument($replacement);
            $this->getJson($url)->assertOk()->assertJsonPath('data.context.certificate.workflow_status', 'reissue_printed');
            $this->postJson($url.'/deliver', $this->delivery())->assertCreated();
            $this->postJson($replacement['print_url'])->assertUnprocessable();
        }
        $this->assertSame($original, $academic->fresh()->getAttributes());
        $this->assertDatabaseCount('certificates', 3);
        $this->assertDatabaseCount('certificate_deliveries', 4);
    }

    public function test_preview_does_not_issue_or_print_and_stale_preview_cannot_be_printed_after_issuance(): void
    {
        $preview = $this->generate('academic');
        $certificate = Certificate::query()->findOrFail($preview['certificate_id']);
        $this->assertSame('pending', $certificate->getRawOriginal('status'));
        $this->getJson($preview['pdf_url'])->assertOk();
        $this->postJson($preview['print_url'])->assertUnprocessable();
        $this->assertNull($certificate->fresh()->printed_at);
        $issued = $this->issue('academic');
        $this->assertSame($certificate->id, $issued->id);
        $this->postJson($preview['print_url'])->assertUnprocessable();
        $fresh = $this->generate('academic');
        $this->printDocument($fresh);
        $this->assertNotNull($issued->fresh()->printed_at);
    }

    public function test_whole_enrollment_issuance_requires_completion_and_retains_type_specific_ownership(): void
    {
        $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/issue', [
            'document_type' => 'academic', 'certificate_number' => 'WHOLE', 'issued_on' => '2026-12-27',
        ])->assertUnprocessable();
        $this->enrollment->update(['status' => 'completed', 'completed_on' => '2026-12-27']);
        $certificate = $this->issue('academic', true);
        $this->assertSame($this->enrollment->id, $certificate->enrollment_id);
        $this->assertNull($certificate->student_stage_record_id);
        $this->printDocument($this->generate('academic', null, true));
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->delivery())->assertCreated();
    }

    public function test_default_academic_template_is_never_offered_or_used_for_unuploaded_types(): void
    {
        $this->templates['academic']->update(['is_default' => true]);
        $this->templates['testimony']->delete();
        $this->templates['transcript']->delete();
        $options = $this->getJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents?stage_record_id='.$this->stage->id)
            ->assertOk()->json('data.documents');
        $documents = collect($options)->keyBy('document_type');
        $this->assertSame($this->templates['academic']->id, $documents['academic']['selected_template_id']);
        foreach (['testimony', 'transcript', 'main', 'provisional'] as $type) {
            $this->assertSame([], $documents[$type]['templates']);
            $this->assertNull($documents[$type]['selected_template_id']);
            $this->assertFalse($documents[$type]['has_template']);
            $this->assertFalse($documents[$type]['can_generate']);
            $this->assertFalse($documents[$type]['can_print']);
            $this->assertFalse($documents[$type]['can_issue']);
            $this->assertStringContainsString('No '.ucfirst($type).' template uploaded', $documents[$type]['template_message']);
            $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents', [
                'stage_record_id' => $this->stage->id,
                'documents' => [['document_type' => $type, 'template_id' => $this->templates['academic']->id]],
            ])->assertNotFound();
            $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/stages/'.$this->stage->id.'/issue', [
                'document_type' => $type, 'template_id' => $this->templates['academic']->id,
                'certificate_number' => 'WRONG-'.$type, 'issued_on' => '2026-12-27',
            ])->assertNotFound();
        }
        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_generated_documents_use_distinct_type_templates_even_when_academic_is_default(): void
    {
        $this->templates['academic']->update(['is_default' => true]);
        foreach (['academic', 'testimony', 'transcript'] as $type) {
            $artifact = $this->generate($type);
            $this->assertSame($this->templates[$type]->id, $artifact['template']['id']);
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open(Storage::disk('local')->path('certificates/generated/'.$artifact['generation_id'].'/document.docx')));
            try {
                $xml = $zip->getFromName('word/document.xml');
                $this->assertStringContainsString('TYPE-TEMPLATE '.$type, $xml);
                if ($type !== 'academic') {
                    $this->assertStringNotContainsString('TYPE-TEMPLATE academic', $xml);
                }
            } finally {
                $zip->close();
            }
        }
    }

    public function test_missing_type_file_blocks_preview_and_issuance_without_using_default(): void
    {
        $this->templates['academic']->update(['is_default' => true]);
        Storage::disk('local')->delete($this->templates['testimony']->template_file_path);
        $options = collect($this->getJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents?stage_record_id='.$this->stage->id)
            ->assertOk()->json('data.documents'))->keyBy('document_type');
        $this->assertFalse($options['testimony']['has_template']);
        $this->assertNull($options['testimony']['selected_template_id']);
        $this->assertFalse($options['testimony']['can_generate']);
        $this->assertStringContainsString('template file is missing', $options['testimony']['template_message']);
        $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents', [
            'stage_record_id' => $this->stage->id,
            'documents' => [['document_type' => 'testimony', 'template_id' => $this->templates['testimony']->id]],
        ])->assertUnprocessable()->assertJsonValidationErrors('template_id');
        $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/stages/'.$this->stage->id.'/issue', [
            'document_type' => 'testimony', 'template_id' => $this->templates['testimony']->id,
            'certificate_number' => 'MISSING-FILE', 'issued_on' => '2026-12-27',
        ])->assertUnprocessable()->assertJsonValidationErrors('template_id');
        $this->assertDatabaseCount('certificates', 0);
    }

    private function placeholderFields(string $type, ?int $reissue = null): array
    {
        $query = http_build_query([
            'document_type' => $type, 'template_id' => $this->templates[$type]->id,
            'stage_record_id' => $this->stage->id, 'reissue_request_id' => $reissue,
        ]);

        return $this->getJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/document-placeholders?'.$query)
            ->assertOk()->json('data');
    }

    private function customizedDocument(string $type, ?array $overrides): array
    {
        $input = ['document_type' => $type, 'template_id' => $this->templates[$type]->id];
        if ($overrides !== null) {
            $input['placeholder_values'] = $overrides;
        }

        return $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents', [
            'stage_record_id' => $this->stage->id, 'documents' => [$input],
        ])->assertCreated()->json('data.documents.0');
    }

    public function test_placeholder_edits_are_escaped_saved_per_type_and_do_not_change_source_records(): void
    {
        $fields = collect($this->placeholderFields('academic')['fields'])->keyBy('key');
        $this->assertSame($this->enrollment->enrollment_code, $fields['student_id']['value']);
        $this->assertSame('', $fields['completed_on']['value']);
        $this->assertSame('', $fields['custom_note']['value']);
        $studentBefore = $this->student->fresh()->getAttributes();
        $enrollmentBefore = $this->enrollment->fresh()->getAttributes();
        $values = ['student_name' => 'Dr. <Custom> & Team', 'completed_on' => null, 'custom_note' => 'Custom certificate text'];
        $artifact = $this->customizedDocument('academic', $values);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path('certificates/generated/'.$artifact['generation_id'].'/document.docx')));
        try {
            $xml = $zip->getFromName('word/document.xml');
            $this->assertStringContainsString('Dr. &lt;Custom&gt; &amp; Team', $xml);
            $this->assertStringContainsString('Custom certificate text', $xml);
            $this->assertStringNotContainsString('{completed_on}', $xml);
        } finally {
            $zip->close();
        }
        $this->assertSame($studentBefore, $this->student->fresh()->getAttributes());
        $this->assertSame($enrollmentBefore, $this->enrollment->fresh()->getAttributes());
        $saved = $this->placeholderFields('academic');
        $this->assertSame($values['student_name'], collect($saved['fields'])->keyBy('key')['student_name']['value']);
        $this->assertSame($this->student->full_name, collect($this->placeholderFields('testimony')['fields'])->keyBy('key')['student_name']['value']);
        $regenerated = $this->customizedDocument('academic', null);
        $manifest = json_decode(Storage::disk('local')->get('certificates/generated/'.$regenerated['generation_id'].'/manifest.json'), true);
        $this->assertSame($values['student_name'], $manifest['placeholder_values']['student_name']);
        $this->customizedDocument('academic', []);
        $reset = $this->placeholderFields('academic');
        $this->assertSame([], $reset['overrides']);
        $this->assertSame($this->student->full_name, collect($reset['fields'])->keyBy('key')['student_name']['value']);
    }

    public function test_blank_placeholder_overrides_are_preserved_and_unknown_or_non_text_values_are_rejected(): void
    {
        $artifact = $this->customizedDocument('academic', ['student_name' => '']);
        $manifest = json_decode(Storage::disk('local')->get('certificates/generated/'.$artifact['generation_id'].'/manifest.json'), true);
        $this->assertSame('', $manifest['placeholder_values']['student_name']);
        foreach ([['not_in_template' => 'No'], ['student_name' => ['nested']], ['student_name' => str_repeat('a', 5001)]] as $values) {
            $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents', [
                'stage_record_id' => $this->stage->id,
                'documents' => [['document_type' => 'academic', 'template_id' => $this->templates['academic']->id, 'placeholder_values' => $values]],
            ])->assertUnprocessable();
        }
    }

    public function test_placeholder_edits_cannot_bypass_delivery_or_leak_into_a_reissue(): void
    {
        $certificate = $this->issue('academic');
        $artifact = $this->customizedDocument('academic', ['custom_note' => 'Original-only text']);
        $this->printDocument($artifact);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->delivery())->assertCreated();
        $this->postJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/documents', [
            'stage_record_id' => $this->stage->id,
            'documents' => [['document_type' => 'academic', 'template_id' => $this->templates['academic']->id, 'placeholder_values' => ['custom_note' => 'Bypass']]],
        ])->assertUnprocessable();
        $id = $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/reissue-requests', ['reason' => 'Replacement'])->assertCreated()->json('data.id');
        $url = self::ROOT.'/reissue-requests/'.$id;
        $this->postJson($url.'/decision', ['decision' => 'approved'])->assertOk();
        $this->postJson($url.'/reissue', ['reissued_at' => now()->toIso8601String()])->assertOk();
        $fields = $this->placeholderFields('academic', $id);
        $this->assertSame([], $fields['overrides']);
        $this->assertSame('', collect($fields['fields'])->keyBy('key')['custom_note']['value']);
    }

    public function test_changing_printed_text_requires_printing_the_new_preview_before_delivery(): void
    {
        $certificate = $this->issue('academic');
        $original = $this->generate('academic');
        $this->printDocument($original);
        $this->assertNotNull($certificate->fresh()->printed_at);
        $updated = $this->customizedDocument('academic', ['custom_note' => 'Updated after first print']);
        $this->assertNull($certificate->fresh()->printed_at);
        $this->postJson($original['print_url'])->assertUnprocessable();
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->delivery())->assertUnprocessable();
        $this->printDocument($updated);
        $this->postJson(self::ROOT.'/certificates/'.$certificate->id.'/deliver', $this->delivery())->assertCreated();
    }

    public function test_placeholder_editor_rejects_other_template_types_and_requires_authentication(): void
    {
        $query = http_build_query(['document_type' => 'testimony', 'template_id' => $this->templates['academic']->id, 'stage_record_id' => $this->stage->id]);
        $this->getJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/document-placeholders?'.$query)->assertNotFound();
        auth()->logout();
        $this->getJson(self::ROOT.'/enrollments/'.$this->enrollment->id.'/document-placeholders?'.$query)->assertUnauthorized();
    }
}
