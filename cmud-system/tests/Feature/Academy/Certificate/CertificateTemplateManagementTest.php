<?php

use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Course;
use App\Models\Security\Permission;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use App\Modules\Academy\Certificate\Services\CertificatePdfConverter;
use App\Modules\Academy\Certificate\Services\CertificatePlaceholderService;
use App\Modules\Academy\Certificate\Services\CertificateTemplateService;
use App\Modules\Institute\Services\Institute\InstituteProfile;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\Support\Academy\EnrollmentController\StudentOverviewTestCase;

uses(StudentOverviewTestCase::class);

function templateDocument(string $text = '${student_name}'): UploadedFile
{
    $word = new PhpWord;
    $word->addSection()->addText($text);
    $path = tempnam(sys_get_temp_dir(), 'template-test-');
    try {
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return UploadedFile::fake()->createWithContent('template.docx', file_get_contents($path));
    } finally {
        unlink($path);
    }
}

function templatePayload(Course $course, array $overrides = []): array
{
    return [...[
        'course_id' => $course->id, 'name' => 'Academic template',
        'document_type' => 'academic', 'is_default' => false,
        'placeholders' => [['key' => 'student_name', 'label' => 'Student Name', 'value_source' => 'student.name', 'required' => true]],
        'file' => templateDocument(),
    ], ...$overrides];
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();
    $this->course = $this->createCourse('TEMPLATES');
    $this->course->update(['status' => 'draft', 'is_active' => false, 'is_available_for_enrollment' => false]);
    $this->actingAs($this->user);
    $this->root = route('academy.certificates.templates.index');
});

it('uploads real DOCX bytes and returns the explicit Inertia contract without private paths', function (): void {
    $payload = templatePayload($this->course, ['is_default' => true]);
    $bytes = file_get_contents($payload['file']->getPathname());
    $payload['placeholders'] = json_encode($payload['placeholders']);
    $this->post($this->root.'?section=academic', $payload)->assertRedirect($this->root.'?course_id='.$this->course->id.'&section=academic')->assertSessionHas('success');
    $template = CertificateTemplate::query()->sole();
    expect($template->version_number)->toBe(1)->and($template->is_default)->toBeTrue()
        ->and($template->placeholders[0]['value_source'])->toBe('student.name')
        ->and(Storage::disk('local')->get($template->template_file_path))->toBe($bytes);
    $this->get($this->root.'?course_id='.$this->course->id)->assertInertia(fn (Assert $page) => $page
        ->component('academy/certificate/templates')->where('selectedCourse.id', $this->course->id)
        ->where('courses.data.0.has_active_academic_template', true)->where('permissions.can_upload', true)
        ->has('academicTemplates', 1)->has('extendedTemplates', 0)
        ->where('academicTemplates.0.download_url', route('academy.certificates.templates.download', $template))
        ->where('academicTemplates.0.preview_url', route('academy.certificates.templates.preview', $template))
        ->missing('academicTemplates.0.template_file_path')->missing('academicTemplates.0.institute_id'));
});

it('supports multiple academic and extended templates and metadata edits', function (): void {
    $this->post($this->root, templatePayload($this->course))->assertSessionHasNoErrors();
    $first = CertificateTemplate::query()->sole();
    $this->post($this->root, templatePayload($this->course, ['name' => 'Second academic']))->assertSessionHasNoErrors();
    foreach (['testimony', 'transcript', 'provisional'] as $type) {
        $this->post($this->root, templatePayload($this->course, ['document_type' => $type]))->assertSessionHasNoErrors();
    }
    $payload = templatePayload($this->course, ['name' => 'Renamed']);
    unset($payload['file'], $payload['course_id']);
    $this->patch(route('academy.certificates.templates.update', $first), $payload)->assertSessionHasNoErrors();
    expect($first->fresh()->name)->toBe('Renamed')->and(CertificateTemplate::query()->count())->toBe(5);
    $this->get($this->root.'?course_id='.$this->course->id.'&section=extended')->assertInertia(fn (Assert $page) => $page->has('academicTemplates', 2)->has('extendedTemplates', 3)->where('filters.section', 'extended'));
});

it('rejects scalar placeholder items during template edits', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $payload = [
        'name' => 'Coordinate template', 'document_type' => 'academic',
        'placeholders' => json_encode(['student_name']),
    ];

    $this->patch(route('academy.certificates.templates.update', $template), $payload)->assertSessionHasErrors('placeholders');
});

it('persists JSON placeholder coordinates and styling and returns them to the edit dialog', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $settings = [['key' => 'student_name', 'label' => 'Student Name', 'value_source' => 'student.name', 'required' => true, 'x_cm' => 4.25, 'y_cm' => 8.5, 'width_cm' => 7, 'font_size_px' => 13, 'bold' => false]];
    $this->patch(route('academy.certificates.templates.update', $template), [
        'name' => $template->name, 'document_type' => 'academic', 'placeholders' => json_encode($settings),
    ])->assertSessionHasNoErrors();
    expect($template->fresh()->placeholders[0]['x_cm'])->toBe(4.25)
        ->and((float) $template->fresh()->placeholders[0]['width_cm'])->toBe(7.0);
    $this->get($this->root.'?course_id='.$this->course->id)->assertInertia(fn (Assert $page) => $page
        ->where('templates.0.placeholders.0.x_cm', 4.25)
        ->where('templates.0.placeholders.0.width_cm', 7)
        ->where('templates.0.placeholders.0.font_size_px', 13)
        ->where('templates.0.placeholders.0.bold', false));
});

it('rejects invalid payloads with field errors and preserves the selected course', function (string $case): void {
    $payload = templatePayload($this->course);
    $field = match ($case) {
        'fake' => 'file', 'size' => 'file', 'extension' => 'file', 'duplicate' => 'placeholders',
        'json' => 'placeholders', 'classification' => 'document_type', 'default' => 'is_default',
    };
    if ($case === 'fake') {
        $payload['file'] = UploadedFile::fake()->createWithContent('bad.docx', 'not a zip');
    }
    if ($case === 'size') {
        $payload['file'] = UploadedFile::fake()->create('large.docx', 10241, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    }
    if ($case === 'extension') {
        $payload['file'] = UploadedFile::fake()->createWithContent('bad.txt', 'text');
    }
    if ($case === 'duplicate') {
        $payload['placeholders'][] = $payload['placeholders'][0];
    }
    if ($case === 'json') {
        $payload['placeholders'] = 'invalid json';
    }
    if ($case === 'classification') {
        $payload['document_type'] = 'academic_certificate';
    }
    if ($case === 'default') {
        $payload['document_type'] = 'transcript';
        $payload['is_default'] = true;
    }
    $url = $this->root.'?course_id='.$this->course->id.'&section=extended';
    $this->from($url)->post($this->root, $payload)->assertRedirect($url)->assertSessionHasErrors($field);
    expect(CertificateTemplate::query()->count())->toBe(0);
})->with(['fake', 'size', 'extension', 'duplicate', 'json', 'classification', 'default']);

it('switches a single default and rejects extended or inactive defaults', function (): void {
    $this->post($this->root, templatePayload($this->course, ['is_default' => true]));
    $first = CertificateTemplate::query()->sole();
    $this->post($this->root, templatePayload($this->course));
    $second = CertificateTemplate::query()->latest('id')->first();
    $this->patch(route('academy.certificates.templates.default', $second))->assertSessionHasNoErrors();
    expect($first->fresh()->is_default)->toBeFalse()->and($second->fresh()->is_default)->toBeTrue();
    $this->patch(route('academy.certificates.templates.status', $second), ['is_active' => false])->assertSessionHasNoErrors();
    $this->patch(route('academy.certificates.templates.default', $second))->assertSessionHasErrors('is_default');
    expect($second->fresh()->is_default)->toBeFalse();
    $this->post($this->root, templatePayload($this->course, ['document_type' => 'transcript']));
    $extended = CertificateTemplate::query()->latest('id')->first();
    $this->patch(route('academy.certificates.templates.default', $extended))->assertSessionHasErrors('is_default');
});

it('protects the last active academic template from deletion deactivation and reclassification', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $this->delete(route('academy.certificates.templates.destroy', $template))->assertSessionHasErrors('template');
    $this->patch(route('academy.certificates.templates.status', $template), ['is_active' => false])->assertSessionHasErrors('template');
    $payload = templatePayload($this->course, ['document_type' => 'transcript']);
    unset($payload['file']);
    $this->patch(route('academy.certificates.templates.update', $template), $payload)->assertSessionHasErrors('template');
    expect($template->fresh()->is_active)->toBeTrue()->and($template->fresh()->category)->toBe('academic');
});

it('replaces the file on the same row increments versions and retains every earlier file', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $firstPath = $template->template_file_path;
    foreach ([2, 3] as $version) {
        $oldPath = $template->fresh()->template_file_path;
        $oldBytes = Storage::disk('local')->get($oldPath);
        $this->post(route('academy.certificates.templates.replace', $template), ['file' => templateDocument('Version '.$version)])->assertSessionHasNoErrors();
        expect($template->fresh()->version_number)->toBe($version)->and(CertificateTemplate::query()->count())->toBe(1)
            ->and(Storage::disk('local')->get($oldPath))->toBe($oldBytes);
    }
    Storage::disk('local')->assertExists($firstPath);
});

it('preserves the enrollment record ID source when editing a template and resolves its numeric value', function (): void {
    $templatePayload = templatePayload($this->course, [
        'placeholders' => [[
            'key' => 'enrollment_record_id', 'label' => 'Enrollment record ID',
            'value_source' => 'enrollment.id', 'required' => true,
        ]],
    ]);
    $this->post($this->root, $templatePayload)->assertSessionHasNoErrors();
    $template = CertificateTemplate::query()->sole();

    $this->patch(route('academy.certificates.templates.update', $template), [
        'name' => $template->name,
        'document_type' => 'academic',
        'placeholders' => json_encode([[
            'key' => 'enrollment_record_id', 'label' => 'Enrollment record ID',
            'value_source' => 'enrollment.id', 'required' => true,
        ]], JSON_THROW_ON_ERROR),
        'is_default' => false,
    ])->assertSessionHasNoErrors();

    $batch = $this->createBatch($this->course, 'ENROLLMENT-ID-SOURCE');
    $enrollment = $this->createEnrollment($this->course, $batch, 'ENROLLMENT-ID-SOURCE');
    $values = app(CertificatePlaceholderService::class)->values(
        $enrollment,
        null,
        null,
        null,
        $template->fresh(),
        ['enrollment_record_id'],
        [],
        'placeholders',
    );

    expect($template->fresh()->placeholders[0]['value_source'])->toBe('enrollment.id')
        ->and($values['enrollment_record_id'])->toBe((string) $enrollment->id);
});

it('authorizes private file responses and blocks all actions without grants', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $this->get(route('academy.certificates.templates.download', $template))->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=certificate-template-v1.docx');
    $this->user->update(['is_super_admin' => false, 'branch_access_mode' => 'all']);
    $this->get($this->root)->assertForbidden();
    $this->get(route('academy.certificates.templates.download', $template))->assertForbidden();
    $this->get(route('academy.certificates.templates.view', $template))->assertForbidden();
    $this->get(route('academy.certificates.templates.preview', $template))->assertForbidden();
    $this->user->permissions()->attach(Permission::query()->where('name', 'academy.certificates.view')->value('id'));
    $this->get($this->root.'?course_id='.$this->course->id)->assertInertia(fn (Assert $page) => $page->where('permissions.can_upload', false)->has('academicTemplates', 1));
    $this->post($this->root, templatePayload($this->course))->assertForbidden();
    $this->patch(route('academy.certificates.templates.update', $template), [])->assertForbidden();
    $this->post(route('academy.certificates.templates.replace', $template), ['file' => templateDocument()])->assertForbidden();
    $this->patch(route('academy.certificates.templates.status', $template), ['is_active' => false])->assertForbidden();
    $this->patch(route('academy.certificates.templates.default', $template))->assertForbidden();
    $this->delete(route('academy.certificates.templates.destroy', $template))->assertForbidden();
});

it('requires a separate default grant even when uploading or updating metadata', function (): void {
    $this->user->update(['is_super_admin' => false, 'branch_access_mode' => 'all']);
    $this->user->permissions()->attach(Permission::query()->whereIn('name', ['academy.certificates.view', 'academy.certificate_templates.upload'])->pluck('id'));
    $this->post($this->root, templatePayload($this->course, ['is_default' => true]))->assertForbidden();
    $this->post($this->root, templatePayload($this->course))->assertSessionHasNoErrors();
});

it('does not expose templates from other institutes or missing records', function (): void {
    $this->get(route('academy.certificates.templates.download', 999999))->assertNotFound();
    $this->post($this->root, templatePayload($this->course, ['course_id' => 999999]))->assertSessionHasErrors('course_id');
    $template = $this->createCertificateTemplate($this->course, 'SCOPED');
    // The database enforces one institute; simulate an out-of-scope profile without invalid fixtures.
    $this->partialMock(InstituteProfile::class, fn ($mock) => $mock->shouldReceive('id')->andReturn(999999));
    $this->post($this->root, templatePayload($this->course))->assertNotFound();
    $this->get($this->root.'?course_id='.$this->course->id)->assertNotFound();
    $this->get(route('academy.certificates.templates.download', $template))->assertNotFound();
});

it('rolls back metadata and removes new files when database persistence fails', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $old = $template->template_file_path;
    $files = Storage::disk('local')->allFiles();
    CertificateTemplate::updating(fn () => throw new RuntimeException('Simulated persistence failure'));
    try {
        $this->post(route('academy.certificates.templates.replace', $template), ['file' => templateDocument('New')])->assertSessionHas('error');
        expect($template->fresh()->template_file_path)->toBe($old)->and($template->fresh()->version_number)->toBe(1)
            ->and(Storage::disk('local')->allFiles())->toBe($files);
    } finally {
        CertificateTemplate::flushEventListeners();
    }
});

it('leaves the previous version intact when storage fails', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $path = $template->template_file_path;
    $originalDisk = Storage::disk('local');
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('putFileAs')->andReturn(false);
    $disk->shouldReceive('delete')->once()->andReturn(true);
    Storage::shouldReceive('disk')->with('local')->andReturn($disk);
    $this->expectException(RuntimeException::class);
    try {
        app(CertificateTemplateService::class)->replace($template, templateDocument('Failure'));
    } finally {
        expect($template->fresh()->template_file_path)->toBe($path)->and($template->fresh()->version_number)->toBe(1);
        $originalDisk->assertExists($path);
    }
});

it('requires an academic template before course activation and preserves existing active courses', function (): void {
    $url = '/api/v1/academy-catalog/courses/'.$this->course->id;
    $this->putJson($url, ['status' => 'active'])->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->post($this->root, templatePayload($this->course));
    $this->putJson($url, ['status' => 'active'])->assertOk();
    $legacy = $this->createCourse('LEGACY');
    $legacy->update(['status' => 'active', 'is_active' => true]);
    $this->putJson('/api/v1/academy-catalog/courses/'.$legacy->id, ['name' => 'Legacy renamed'])->assertOk();
});

it('deletes unused templates when another academic template remains and protects referenced templates', function (): void {
    $first = $this->createCertificateTemplate($this->course, 'REFERENCED');
    $second = $this->createCertificateTemplate($this->course, 'UNUSED');
    $enrollment = $this->createEnrollment($this->course, $this->createBatch($this->course, 'REFERENCE'), 'REFERENCE');
    $this->createCertificate($enrollment, $first, 'REFERENCE', 'issued');
    $this->delete(route('academy.certificates.templates.destroy', $first))->assertSessionHasErrors('template');
    $this->delete(route('academy.certificates.templates.destroy', $second))->assertSessionHasNoErrors();
    expect(CertificateTemplate::query()->count())->toBe(1);
});

it('cleans a newly uploaded file after a real database write failure', function (): void {
    DB::statement("CREATE TRIGGER fail_template_insert BEFORE INSERT ON certificate_templates BEGIN SELECT RAISE(ABORT, 'simulated write failure'); END");
    $this->post($this->root, templatePayload($this->course))->assertSessionHasErrors('template')->assertSessionHas('error');
    expect(CertificateTemplate::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('enforces default uniqueness in the database independently of HTTP validation', function (): void {
    $first = $this->createCertificateTemplate($this->course, 'DEFAULT-ONE');
    $second = $this->createCertificateTemplate($this->course, 'DEFAULT-TWO');
    $first->update(['is_default' => true]);
    expect(fn () => $second->update(['is_default' => true]))->toThrow(QueryException::class);
});

it('selects the academic default for the existing issuance workflow instead of an extended template', function (): void {
    $default = $this->createCertificateTemplate($this->course, 'DEFAULT');
    $default->update(['is_default' => true]);
    $newer = $this->createCertificateTemplate($this->course, 'NEWER');
    $newer->update(['version_number' => 20]);
    $extended = $this->createCertificateTemplate($this->course, 'EXTENDED');
    $extended->update(['category' => 'extended', 'document_type' => 'transcript', 'version_number' => 100]);
    $batch = $this->createBatch($this->course, 'SELECTION');
    $enrollment = $this->createEnrollment($this->course, $batch, 'SELECTION');
    $stage = $this->createCourseStage($this->course, 'SELECTION', 1);
    $stage->update(['certificate_enabled' => true, 'requires_exam' => false]);
    $record = $this->createStageRecord($enrollment, $stage, $batch, 'SELECTION', 'completed');
    $this->postJson('/api/v1/enrollments/'.$enrollment->id.'/stages/'.$record->id.'/certificates', [
        'certificate_number' => 'SELECTION-001', 'issued_on' => '2026-12-27',
    ])->assertCreated();
    expect($record->certificates()->sole()->certificate_template_id)->toBe($default->id);
});

it('searches and paginates courses while preserving selected course and section', function (): void {
    foreach (range(1, 16) as $number) {
        $this->createCourse('SEARCH-'.$number);
    }
    $this->get($this->root.'?course_id='.$this->course->id.'&search=search&section=extended')
        ->assertInertia(fn (Assert $page) => $page->has('courses.data', 15)->where('courses.total', 16)
            ->where('selectedCourse.id', $this->course->id)->where('filters.section', 'extended'));
});

it('serves the unchanged template as an inline PDF preview and cleans temporary files after streaming', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $source = Storage::disk('local')->get($template->template_file_path);
    $files = Storage::disk('local')->allFiles();
    $this->mock(CertificatePdfConverter::class, function ($mock) use ($source): void {
        $mock->shouldReceive('binary')->once()->andReturn('local-office');
        $mock->shouldReceive('convert')->once()->andReturnUsing(function (string $docx) use ($source): string {
            expect(file_get_contents($docx))->toBe($source);
            $pdf = dirname($docx).'/template.pdf';
            file_put_contents($pdf, "%PDF-1.4\nPreview\n%%EOF");

            return $pdf;
        });
    });
    $response = $this->get(route('academy.certificates.templates.view', $template))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename=certificate-template-v1.pdf');
    expect($response->streamedContent())->toStartWith('%PDF-')
        ->and(Storage::disk('local')->allFiles())->toBe($files)
        ->and(Storage::disk('local')->get($template->template_file_path))->toBe($source)
        ->and($template->fresh()->version_number)->toBe(1);
    $this->get(route('academy.certificates.templates.download', $template))->assertHeader('Content-Disposition', 'attachment; filename=certificate-template-v1.docx');
});

it('explains unavailable preview conversion without downloading the DOCX automatically', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $files = Storage::disk('local')->allFiles();
    $this->mock(CertificatePdfConverter::class, function ($mock): void {
        $mock->shouldReceive('binary')->once()->andReturnNull();
        $mock->shouldNotReceive('convert');
    });
    $this->get(route('academy.certificates.templates.view', $template))
        ->assertRedirect($this->root.'?course_id='.$this->course->id.'&section=academic')
        ->assertSessionHas('error', 'Browser preview requires LibreOffice on the server. You can still download the original DOCX.');
    expect(Storage::disk('local')->allFiles())->toBe($files);
});

it('cleans failed previews and keeps internal conversion errors out of the response', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $files = Storage::disk('local')->allFiles();
    $this->mock(CertificatePdfConverter::class, function ($mock): void {
        $mock->shouldReceive('binary')->once()->andReturn('local-office');
        $mock->shouldReceive('convert')->once()->andReturnUsing(function (string $docx): never {
            file_put_contents(dirname($docx).'/partial.pdf', 'partial');
            throw new RuntimeException('Internal converter error with private paths.');
        });
    });
    $this->get(route('academy.certificates.templates.view', $template))->assertRedirect()
        ->assertSessionHas('error', 'The browser preview could not be created. Please try again or download the original template.');
    expect(Storage::disk('local')->allFiles())->toBe($files);
});

it('returns not found for previewing a missing source file before conversion', function (): void {
    $template = $this->createCertificateTemplate($this->course, 'MISSING-FILE');
    $this->mock(CertificatePdfConverter::class, function ($mock): void {
        $mock->shouldNotReceive('binary');
        $mock->shouldNotReceive('convert');
    });
    $this->get(route('academy.certificates.templates.view', $template))->assertNotFound();
});

it('renders a real browser preview with the installed local converter', function (): void {
    if (app(CertificatePdfConverter::class)->binary() === null) {
        $this->markTestSkipped('LibreOffice is not installed.');
    }
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $files = Storage::disk('local')->allFiles();
    $response = $this->get(route('academy.certificates.templates.view', $template))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->streamedContent())->toStartWith('%PDF-')->and(Storage::disk('local')->allFiles())->toBe($files);
});

it('opens a browser-independent preview page with only authorized URLs and template metadata', function (): void {
    $this->post($this->root, templatePayload($this->course));
    $template = CertificateTemplate::query()->sole();
    $this->get(route('academy.certificates.templates.preview', $template))
        ->assertInertia(fn (Assert $page) => $page->component('academy/certificate/preview')
            ->where('template.id', $template->id)
            ->where('docxUrl', route('academy.certificates.templates.download', $template))
            ->where('downloadUrl', route('academy.certificates.templates.download', $template))
            ->missing('template.template_file_path'));
    Storage::disk('local')->delete($template->template_file_path);
    $this->get(route('academy.certificates.templates.preview', $template))->assertNotFound();
});

it('removes trailing empty paragraphs and page breaks only from the disposable preview copy', function (): void {
    $file = templateDocument('Certificate {student_name}');
    $copy = tempnam(sys_get_temp_dir(), 'template-layout-');
    file_put_contents($copy, file_get_contents($file->getPathname()));
    $zip = new ZipArchive;
    $zip->open($copy);
    $xml = $zip->getFromName('word/document.xml');
    $xml = str_replace('<w:sectPr>', '<w:p><w:r><w:br w:type="page"/></w:r></w:p><w:p/><w:p/><w:sectPr>', $xml);
    expect($xml)->toContain('w:type="page"');
    $zip->addFromString('word/document.xml', $xml);
    $zip->close();
    $bytes = file_get_contents($copy);
    unlink($copy);
    $file = UploadedFile::fake()->createWithContent('template.docx', $bytes);
    $this->post($this->root, templatePayload($this->course, ['file' => $file]));
    $template = CertificateTemplate::query()->sole();
    $this->mock(CertificatePdfConverter::class, function ($mock): void {
        $mock->shouldReceive('binary')->once()->andReturn('local-office');
        $mock->shouldReceive('convert')->once()->andReturnUsing(function (string $docx): string {
            $zip = new ZipArchive;
            $zip->open($docx);
            $document = new DOMDocument;
            $document->loadXML($zip->getFromName('word/document.xml'));
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            expect($xpath->query('//w:br[@w:type="page"]')->length)->toBe(0)
                ->and($xpath->query('/w:document/w:body/w:p')->length)->toBe(1)
                ->and($xpath->query('//w:sectPr')->length)->toBe(1)
                ->and($document->textContent)->toContain('Certificate {student_name}');
            $zip->close();
            $pdf = dirname($docx).'/template.pdf';
            file_put_contents($pdf, "%PDF-1.4\nPreview\n%%EOF");

            return $pdf;
        });
    });
    $response = $this->get(route('academy.certificates.templates.view', $template))->assertOk();
    expect($response->streamedContent())->toStartWith('%PDF-')
        ->and(Storage::disk('local')->get($template->template_file_path))->toBe($bytes)
        ->and($template->fresh()->version_number)->toBe(1);
});

it('keeps intentional page breaks between certificate content pages', function (): void {
    $file = templateDocument('Page one');
    $copy = tempnam(sys_get_temp_dir(), 'template-layout-');
    file_put_contents($copy, file_get_contents($file->getPathname()));
    $zip = new ZipArchive;
    $zip->open($copy);
    $xml = $zip->getFromName('word/document.xml');
    $xml = str_replace('<w:sectPr>', '<w:p><w:r><w:br w:type="page"/></w:r></w:p><w:p><w:r><w:t>Page two</w:t></w:r></w:p><w:sectPr>', $xml);
    expect($xml)->toContain('Page two');
    $zip->addFromString('word/document.xml', $xml);
    $zip->close();
    $bytes = file_get_contents($copy);
    unlink($copy);
    $file = UploadedFile::fake()->createWithContent('template.docx', $bytes);
    $this->post($this->root, templatePayload($this->course, ['file' => $file]));
    $template = CertificateTemplate::query()->sole();
    $this->mock(CertificatePdfConverter::class, function ($mock) use ($bytes): void {
        $mock->shouldReceive('binary')->once()->andReturn('local-office');
        $mock->shouldReceive('convert')->once()->andReturnUsing(function (string $docx) use ($bytes): string {
            expect(file_get_contents($docx))->toBe($bytes);
            $pdf = dirname($docx).'/template.pdf';
            file_put_contents($pdf, "%PDF-1.4\nPreview\n%%EOF");

            return $pdf;
        });
    });
    expect($this->get(route('academy.certificates.templates.view', $template))->assertOk()->streamedContent())->toStartWith('%PDF-');
});

it('accepts each of the five certificate types without a category field', function (string $type): void {
    $payload = templatePayload($this->course, ['document_type' => $type]);
    expect($payload)->not->toHaveKey('category');
    $this->post($this->root, $payload)->assertSessionHasNoErrors();
    $template = CertificateTemplate::query()->sole();
    expect($template->document_type)->toBe(CertificateTemplateType::from($type));
    $this->get($this->root.'?course_id='.$this->course->id)->assertInertia(fn (Assert $page) => $page
        ->where('documentTypes', ['academic' => 'Academic', 'testimony' => 'Testimony', 'transcript' => 'Transcript', 'main' => 'Main', 'provisional' => 'Provisional'])
        ->where('templates.0.document_type', $type));
})->with(['academic', 'testimony', 'transcript', 'main', 'provisional']);

it('supports Main defaults and course activation while preserving last-template protection', function (): void {
    $this->post($this->root, templatePayload($this->course, ['document_type' => 'main', 'is_default' => true]))->assertSessionHasNoErrors();
    $main = CertificateTemplate::query()->sole();
    $this->putJson('/api/v1/academy-catalog/courses/'.$this->course->id, ['status' => 'active'])->assertOk();
    $this->delete(route('academy.certificates.templates.destroy', $main))->assertSessionHasErrors('template');
    $this->patch(route('academy.certificates.templates.status', $main), ['is_active' => false])->assertSessionHasErrors('template');
    $this->post($this->root, templatePayload($this->course, ['is_default' => true]))->assertSessionHasNoErrors();
    expect($main->fresh()->is_default)->toBeFalse();
    $this->patch(route('academy.certificates.templates.default', $main))->assertSessionHasNoErrors();
    expect($main->fresh()->is_default)->toBeTrue();
});

it('shows every course template and discards retired type filters after mutations', function (): void {
    foreach (['academic', 'main', 'transcript'] as $type) {
        $this->post($this->root.'?document_type=main', templatePayload($this->course, ['document_type' => $type]))
            ->assertRedirect($this->root.'?course_id='.$this->course->id.'&section=academic')->assertSessionHasNoErrors();
    }
    $this->get($this->root.'?course_id='.$this->course->id.'&document_type=main')->assertInertia(fn (Assert $page) => $page
        ->has('templates', 3)->missing('filters.document_type'));
    $this->get($this->root.'?course_id='.$this->course->id.'&document_type=academic_certificate')->assertInertia(fn (Assert $page) => $page->has('templates', 3));
});

it('derives the internal legacy grouping from the selected type rather than client input', function (): void {
    $this->post($this->root, templatePayload($this->course, ['document_type' => 'main', 'category' => 'extended']))->assertSessionHasNoErrors();
    expect(CertificateTemplate::query()->sole()->category)->toBe('academic');
    $this->post($this->root, templatePayload($this->course, ['document_type' => 'transcript', 'category' => 'academic', 'is_default' => true]))->assertSessionHasErrors('is_default');
});

it('migrates legacy academic type values in place without changing files or template IDs', function (): void {
    $this->post($this->root, templatePayload($this->course, ['is_default' => true]));
    $template = CertificateTemplate::query()->sole();
    $path = $template->template_file_path;
    $bytes = Storage::disk('local')->get($path);
    $migration = require database_path('migrations/2026_12_27_000003_simplify_certificate_template_types.php');
    $migration->down();
    expect(DB::table('certificate_templates')->where('id', $template->id)->value('document_type'))->toBe('academic_certificate');
    $migration->up();
    expect($template->fresh()->document_type)->toBe(CertificateTemplateType::Academic)
        ->and($template->fresh()->template_file_path)->toBe($path)
        ->and($template->fresh()->is_default)->toBeTrue()
        ->and(Storage::disk('local')->get($path))->toBe($bytes);
});
