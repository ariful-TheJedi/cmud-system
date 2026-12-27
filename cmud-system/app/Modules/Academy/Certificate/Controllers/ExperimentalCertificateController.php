<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academy\Certificate\Services\ExperimentalCertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Authenticated endpoints for the isolated certificate template experiment. */
class ExperimentalCertificateController extends Controller
{
    public function index(Request $request, ExperimentalCertificateService $certificates): JsonResponse
    {
        return response()->json(['data' => $certificates->index($request->user())]);
    }

    public function enrollments(Request $request, ExperimentalCertificateService $certificates): JsonResponse
    {
        $data = $request->validate(['course_id' => ['required', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $certificates->enrollments($request->user(), (int) $data['course_id'], trim($data['search'] ?? ''))]);
    }

    public function store(Request $request, ExperimentalCertificateService $certificates): JsonResponse
    {
        $data = $request->validate([
            'course_id' => ['required', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:150'],
            'file' => ['required', 'file', 'mimes:docx', 'extensions:docx', 'max:10240'],
        ]);

        return response()->json(['data' => $certificates->upload($request->user(), (int) $data['course_id'], $data['name'], $request->file('file'))], 201);
    }

    public function generate(Request $request, string $template, ExperimentalCertificateService $certificates): StreamedResponse
    {
        $data = $request->validate([
            'enrollment_id' => ['required', 'integer', 'min:1'], 'format' => ['required', 'in:pdf,docx'],
            'issue_date' => ['required', 'date_format:Y-m-d'], 'certificate_number' => ['nullable', 'string', 'max:100'],
        ]);
        $result = $certificates->generate($request->user(), $template, $data);

        // Generated student files are streamed through authorization and removed after the response.
        return response()->streamDownload(function () use ($result): void {
            try {
                $stream = fopen($result['path'], 'rb');
                if ($stream === false) {
                    throw new \RuntimeException('The generated document could not be opened.');
                }
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            } finally {
                Storage::disk('local')->deleteDirectory($result['directory']);
            }
        }, $result['filename'], [
            'Content-Type' => $data['format'] === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sample(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $word = new PhpWord;
            $word->setDefaultFontName('Arial');
            $word->setDefaultFontSize(12);
            $section = $word->addSection(['pageSizeW' => 16838, 'pageSizeH' => 11906, 'marginTop' => 1400, 'marginLeft' => 1400, 'marginRight' => 1400]);
            $section->addText('{institute_name}', ['bold' => true, 'size' => 20, 'color' => '17375C'], ['alignment' => 'center']);
            $section->addText('CERTIFICATE OF COMPLETION', ['bold' => true, 'size' => 26, 'color' => '087586'], ['alignment' => 'center', 'spaceAfter' => 600]);
            $section->addText('This is to certify that {student_name}', ['size' => 18], ['alignment' => 'center', 'spaceAfter' => 260]);
            $section->addText('Enrollment ID: {enrollment_id}     BMDC: {bmdc_number}', [], ['alignment' => 'center', 'spaceAfter' => 260]);
            $section->addText('has completed {course_name}.', ['size' => 16], ['alignment' => 'center', 'spaceAfter' => 260]);
            $section->addText('Enrollment: {enrollment_code}     Batch: {batch_name}', [], ['alignment' => 'center', 'spaceAfter' => 600]);
            $section->addText('Certificate no: {certificate_number}     Issue date: {issue_date}', [], ['alignment' => 'center']);
            IOFactory::createWriter($word, 'Word2007')->save('php://output');
        }, 'certificate-template-example.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }
}
