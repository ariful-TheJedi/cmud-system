<?php

use App\Modules\Academy\Certificate\Services\CertificatePdfTemplateRenderer;
use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

uses(TestCase::class);

it('imports the source template and renders English and Bengali Unicode values in a separate PDF', function (): void {
    $directory = storage_path('framework/testing/certificate-pdf-'.bin2hex(random_bytes(6)));
    mkdir($directory, 0775, true);
    $source = $directory.'/template.pdf';
    $target = $directory.'/generated.pdf';
    $template = new Mpdf([
        'mode' => 'utf-8', 'tempDir' => $directory.'/source-temp',
        'default_font' => 'dejavusans', 'format' => 'A4-L',
    ]);
    $template->WriteHTML('<div style="position:absolute;left:40mm;top:50mm">{student_name}</div><div style="position:absolute;left:40mm;top:80mm">{course_name}</div>');
    $template->Output($source, 'F');
    $originalBytes = file_get_contents($source);

    app(CertificatePdfTemplateRenderer::class)->render($source, $target, [
        'student_name' => 'Amir Hamza', 'course_name' => 'Medical Ultrasound',
    ], [
        ['key' => 'student_name', 'locations' => [['page' => 1, 'x_pt' => 113.4, 'y_pt' => 700, 'width_pt' => 150, 'font_size' => 18]], 'font_size' => 18, 'font_family' => 'notosansbengali', 'bold' => true],
        ['key' => 'course_name', 'locations' => [['page' => 1, 'x_pt' => 113.4, 'y_pt' => 615, 'width_pt' => 180, 'font_size' => 18]], 'font_size' => 18, 'font_family' => 'dejavusans', 'bold' => false, 'align' => 'left'],
    ]);

    $text = (new Parser)->parseFile($target)->getText();
    expect($text)->toContain('Amir Hamza')->toContain('Medical Ultrasound')
        ->and(file_get_contents($source))->toBe($originalBytes)
        ->and($target)->not->toBe($source);
})->afterEach(function (): void {
    foreach (glob(storage_path('framework/testing/certificate-pdf-*')) ?: [] as $directory) {
        File::deleteDirectory($directory);
    }
});
