<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Academy\Certificate\Certificate;
use App\Modules\Academy\Certificate\Enums\CertificateTemplateType;
use App\Modules\Academy\Certificate\Requests\CertificatePlaceholderValuesRequest;
use App\Modules\Academy\Certificate\Requests\GenerateCertificateDocumentsRequest;
use App\Modules\Academy\Certificate\Services\CertificateAccessService;
use App\Modules\Academy\Certificate\Services\CertificateDocumentIdentityService;
use App\Modules\Academy\Certificate\Services\CertificateDocumentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CertificateDocumentController extends Controller
{
    public function historyPreview(Request $request, int $certificate, string $generation, CertificateDocumentService $documents): JsonResponse
    {
        return response()->json(['data' => $documents->historyDescriptor($documents->historicalArtifact($certificate, $generation, $request->user()))]);
    }

    public function historyFile(Request $request, int $certificate, string $generation, CertificateDocumentService $documents): BinaryFileResponse
    {
        $documents->historicalArtifact($certificate, $generation, $request->user());

        return response()->file(Storage::disk('local')->path('certificates/generated/'.$generation.'/document.pdf'), [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function placeholders(CertificatePlaceholderValuesRequest $request, int $enrollment, CertificateDocumentService $documents): JsonResponse
    {
        return response()->json(['data' => $documents->placeholderOptions($enrollment, $request->validated(), $request->user())]);
    }

    public function index(Request $request, int $enrollment, CertificateDocumentService $documents): JsonResponse
    {
        $data = $request->validate(['stage_record_id' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['data' => $documents->options($enrollment, $data['stage_record_id'] ?? null, $request->user())]);
    }

    public function generate(GenerateCertificateDocumentsRequest $request, int $enrollment, CertificateDocumentService $documents): JsonResponse
    {
        try {
            return response()->json(['data' => ['documents' => $documents->generate($enrollment, $request->validated(), $request->user())]], 201);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (HttpExceptionInterface|ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Document generation failed. Please try again; no delivery or issuance status was changed.'], 503);
        }
    }

    public function assign(Request $request, int $certificate, CertificateAccessService $access, CertificateDocumentIdentityService $identities): JsonResponse
    {
        $data = $request->validate(['document_type' => ['required', Rule::enum(CertificateTemplateType::class)]]);

        return DB::transaction(function () use ($request, $certificate, $access, $identities, $data): JsonResponse {
            $record = $access->lockCertificate($certificate, $request->user());
            $identities->assign($record, $data['document_type']);

            return response()->json(['data' => ['id' => $record->id, 'document_type' => $record->document_type]]);
        });
    }

    public function preview(Request $request, string $generation, CertificateDocumentService $documents): Response
    {
        try {
            $manifest = $documents->artifact($generation, $request->user());
        } catch (ValidationException $exception) {
            abort(409, $exception->getMessage());
        }
        $data = $documents->transform($manifest);

        return Inertia::render('academy/certificate/document-preview', [
            'document' => $data,
            'studentName' => Certificate::query()->findOrFail($manifest['certificate_id'])->recipient_name,
            'backUrl' => route('academy.certificates'),
            'printMode' => $request->boolean('print'),
        ]);
    }

    public function download(Request $request, string $generation, CertificateDocumentService $documents): BinaryFileResponse
    {
        $data = $request->validate(['format' => ['required', 'in:pdf,docx']]);
        $manifest = $documents->artifact($generation, $request->user());
        $path = 'certificates/generated/'.$generation.'/document.'.$data['format'];
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path), $manifest['document_type'].'-'.$generation.'.'.$data['format'], [
            'Content-Type' => $data['format'] === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function print(Request $request, string $generation, CertificateDocumentService $documents): JsonResponse
    {
        $manifest = $documents->artifact($generation, $request->user(), true);

        return response()->json(['data' => [...$documents->transform($manifest), 'print_page_url' => route('certificate-control.documents.preview', ['generation' => $generation, 'print' => 1])]]);
    }
}
