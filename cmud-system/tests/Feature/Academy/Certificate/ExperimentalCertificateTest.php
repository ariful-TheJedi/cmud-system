<?php

namespace Tests\Feature\Academy\Certificate;

use App\Models\Academy\Enrollment;
use App\Models\Institute\Branch;
use App\Models\Security\Permission;
use App\Modules\Academy\Certificate\Services\CertificatePdfConverter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Symfony\Component\Process\Process;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;
use ZipArchive;

class ExperimentalCertificateTest extends StudentOverviewTestCase
{
    private const ROOT = '/api/v1/certificate-experiments';

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->user);
        $course = $this->createCourse('TEMPLATE-LAB');
        $this->enrollment = $this->createEnrollment($course, $this->createBatch($course, 'TEMPLATE-LAB'), 'TEMPLATE-LAB');
        $this->student->update(['full_name' => 'Dr. A & B <M>', 'bmdc_number' => 'BMDC-123']);
    }

    /** Build a real Word package, including placeholders split by Word text formatting. */
    private function document(string $text = 'Enrollment {enrollment_code} BMDC {bmdc_number}'): UploadedFile
    {
        $word = new PhpWord;
        $section = $word->addSection();
        $section->addHeader()->addText('{institute_name}');
        $run = $section->addTextRun();
        $run->addText('{student', ['bold' => true]);
        $run->addText('_name}');
        $section->addText($text);
        $section->addFooter()->addText('{issue_date}');
        $path = tempnam(sys_get_temp_dir(), 'certificate-lab-');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($path);

            return UploadedFile::fake()->createWithContent('certificate.docx', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    private function upload(?UploadedFile $file = null): array
    {
        return $this->post(self::ROOT.'/templates', [
            'course_id' => $this->enrollment->course_id, 'name' => 'Academic certificate',
            'file' => $file ?? $this->document(),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
    }

    /** Some Word exporters omit the optional settings part and use a default XML content type. */
    private function minimalDocument(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'minimal-certificate-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>{student_name}</w:t></w:r></w:p><w:sectPr><w:pgSz w:w="11906" w:h="16838"/></w:sectPr></w:body></w:document>');
        $zip->close();
        try {
            return UploadedFile::fake()->createWithContent('minimal-template.docx', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function test_filling_a_minimal_template_does_not_insert_empty_settings_xml(): void
    {
        $template = $this->upload($this->minimalDocument());
        $response = $this->postJson(self::ROOT.'/templates/'.$template['id'].'/generate', $this->payload())->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'minimal-filled-');
        file_put_contents($path, $response->streamedContent());
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $this->assertFalse($zip->locateName('word/settings.xml'));
            $this->assertStringContainsString('Dr. A &amp; B &lt;M&gt;', $zip->getFromName('word/document.xml'));
        } finally {
            $zip->close();
            unlink($path);
        }
    }

    private function payload(string $format = 'docx'): array
    {
        return ['enrollment_id' => $this->enrollment->id, 'format' => $format, 'issue_date' => '2026-12-27', 'certificate_number' => 'TEST-001'];
    }

    public function test_upload_persists_private_templates_and_exposes_detected_placeholders(): void
    {
        $template = $this->upload();
        $this->assertContains('student_name', $template['placeholders']);
        $this->assertContains('institute_name', $template['placeholders']);
        $this->assertContains('issue_date', $template['placeholders']);
        Storage::disk('local')->assertExists('certificates/experimental/'.$this->institute->id.'/templates/'.$template['id'].'.docx');
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->getJson(self::ROOT)->assertOk()->assertJsonPath('data.templates.0.id', $template['id']);
        $this->assertDatabaseCount('certificates', 0);
        $this->assertDatabaseCount('certificate_templates', 0);
    }

    public function test_application_bootstrap_emits_no_bytes_before_binary_downloads(): void
    {
        // Streamed-response assertions alone miss bytes accidentally emitted by config files.
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();'], base_path());
        $process->mustRun();
        $this->assertSame('', $process->getOutput(), 'Application startup must not prepend text or BOM bytes to document downloads.');
    }

    public function test_example_template_download_is_a_readable_word_document_and_can_be_uploaded(): void
    {
        $response = $this->get(self::ROOT.'/sample')->assertOk()->assertDownload('certificate-template-example.docx');
        $body = $response->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $body);
        $path = tempnam(sys_get_temp_dir(), 'downloaded-template-');
        file_put_contents($path, $body);
        try {
            $word = IOFactory::load($path, 'Word2007');
            $this->assertCount(1, $word->getSections());
        } finally {
            unlink($path);
        }
        $template = $this->upload(UploadedFile::fake()->createWithContent('downloaded-example.docx', $body));
        $this->assertContains('student_name', $template['placeholders']);
    }

    public function test_experimental_page_uses_certificate_page_access(): void
    {
        $this->get('/academy/certificates/experimental')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('academy/certificate/experiment'));
        $this->user->forceFill(['is_super_admin' => false, 'branch_access_mode' => 'all'])->save();
        $this->get('/academy/certificates/experimental')->assertForbidden();
    }

    public function test_templates_can_be_uploaded_before_a_courses_first_enrollment(): void
    {
        $course = $this->createCourse('NOT-YET-ENROLLED');
        $this->post(self::ROOT.'/templates', [
            'course_id' => $course->id, 'name' => 'Future course template', 'file' => $this->document(),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.course_id', $course->id);
    }

    public function test_filled_word_preserves_design_and_replaces_split_header_and_footer_placeholders(): void
    {
        $template = $this->upload();
        $response = $this->postJson(self::ROOT.'/templates/'.$template['id'].'/generate', $this->payload())->assertOk();
        $body = $response->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'filled-certificate-');
        file_put_contents($path, $body);
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $xml = $zip->getFromName('word/document.xml');
            $this->assertStringContainsString('Dr. A &amp; B &lt;M&gt;', $xml);
            $this->assertStringContainsString($this->enrollment->enrollment_code, $xml);
            $this->assertStringContainsString('BMDC-123', $xml);
            $this->assertStringContainsString('<w:b', $xml);
            $this->assertStringNotContainsString('{student', $xml);
            $this->assertStringContainsString($this->institute->name, $zip->getFromName('word/header1.xml'));
            $this->assertStringContainsString('27 December 2026', $zip->getFromName('word/footer1.xml'));
        } finally {
            $zip->close();
            unlink($path);
        }
        $this->assertSame([], Storage::disk('local')->allFiles('certificates/experimental/'.$this->institute->id.'/generated'));
        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_enrollment_search_is_course_scoped_and_includes_available_student_data(): void
    {
        $this->getJson(self::ROOT.'/enrollments?course_id='.$this->enrollment->course_id.'&search=BMDC-123')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.values.student_name', 'Dr. A & B <M>')
            ->assertJsonPath('data.0.values.enrollment_id', $this->enrollment->enrollment_code)
            ->assertJsonPath('data.0.values.student_id', $this->enrollment->enrollment_code)
            ->assertJsonPath('data.0.values.student_code', $this->enrollment->enrollment_code)
            ->assertJsonPath('data.0.values.id', $this->enrollment->enrollment_code);
        $this->getJson(self::ROOT.'/enrollments?course_id='.$this->enrollment->course_id.'&search=missing')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_unknown_placeholders_and_invalid_word_files_are_rejected(): void
    {
        foreach ([$this->document('{unknown_student_field}'), UploadedFile::fake()->createWithContent('bad.docx', 'not a Word document')] as $file) {
            $this->post(self::ROOT.'/templates', ['course_id' => $this->enrollment->course_id, 'name' => 'Invalid', 'file' => $file], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_generation_rejects_an_enrollment_from_another_course(): void
    {
        $template = $this->upload();
        $otherCourse = $this->createCourse('OTHER-TEMPLATE');
        $other = $this->createEnrollment($otherCourse, $this->createBatch($otherCourse, 'OTHER-TEMPLATE'), 'OTHER-TEMPLATE');
        $this->postJson(self::ROOT.'/templates/'.$template['id'].'/generate', [...$this->payload(), 'enrollment_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('enrollment_id');
    }

    public function test_view_permission_does_not_allow_upload_or_generation_and_guests_are_denied(): void
    {
        $template = $this->upload();
        $this->user->forceFill(['is_super_admin' => false, 'branch_access_mode' => 'all'])->save();
        $permission = Permission::query()->firstOrCreate(['name' => 'academy.certificates.view', 'guard_name' => 'web']);
        $this->user->permissions()->attach($permission->id);
        $this->getJson(self::ROOT)->assertOk();
        $this->postJson(self::ROOT.'/templates', [])->assertForbidden();
        $this->postJson(self::ROOT.'/templates/'.$template['id'].'/generate', $this->payload())->assertForbidden();
        auth()->logout();
        $this->getJson(self::ROOT)->assertUnauthorized();
        $this->postJson(self::ROOT.'/templates/'.$template['id'].'/generate', $this->payload())->assertUnauthorized();
    }

    public function test_generation_cannot_read_an_enrollment_in_an_unassigned_branch(): void
    {
        $template = $this->upload();
        $otherBranch = Branch::query()->create([
            'institute_id' => $this->institute->id, 'code' => 'TEMPLATE-OTHER', 'name' => 'Other branch',
            'phone' => '01700000123', 'address' => 'Test address', 'is_active' => true,
        ]);
        $otherEnrollment = $this->enrollment->replicate();
        $otherEnrollment->fill(['enrollment_code' => 'ENR-OTHER-BRANCH', 'branch_id' => $otherBranch->id])->save();
        $this->user->forceFill(['is_super_admin' => false, 'branch_access_mode' => 'assigned'])->save();
        $this->branch->users()->attach($this->user->id);
        foreach (['academy.certificates.view', 'academy.certificates.issue'] as $key) {
            $permission = Permission::query()->firstOrCreate(['name' => $key, 'guard_name' => 'web']);
            $this->user->permissions()->attach($permission->id);
        }
        $this->postJson(self::ROOT.'/templates/'.$template['id'].'/generate', [...$this->payload(), 'enrollment_id' => $otherEnrollment->id])->assertNotFound();
    }

    public function test_pdf_can_be_printed_using_the_local_converter_when_available(): void
    {
        if (app(CertificatePdfConverter::class)->binary() === null) {
            $this->markTestSkipped('LibreOffice is not installed.');
        }
        foreach ([$this->document(), $this->minimalDocument()] as $file) {
            $template = $this->upload($file);
            $response = $this->postJson(self::ROOT.'/templates/'.$template['id'].'/generate', $this->payload('pdf'))->assertOk();
            $this->assertStringStartsWith('%PDF-', $response->streamedContent());
        }
        $this->assertDatabaseCount('certificates', 0);
    }
}
