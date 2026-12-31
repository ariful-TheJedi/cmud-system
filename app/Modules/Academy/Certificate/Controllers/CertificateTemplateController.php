<?php

namespace App\Modules\Academy\Certificate\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Academy\Certificate\CertificateTemplate;
use App\Models\Academy\Course;
use App\Modules\Academy\Certificate\Policies\CertificateTemplatePolicy;
use App\Modules\Academy\Certificate\Requests\ReplaceTemplateRequest;
use App\Modules\Academy\Certificate\Requests\TemplateMetadataRequest;
use App\Modules\Academy\Certificate\Requests\TemplateStatusRequest;
use App\Modules\Academy\Certificate\Requests\UploadTemplateRequest;
use App\Modules\Academy\Certificate\Services\CertificateTemplatePageData;
use App\Modules\Academy\Certificate\Services\CertificateTemplatePreviewService;
use App\Modules\Academy\Certificate\Services\CertificateTemplateService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CertificateTemplateController extends Controller
{
    public function __construct(private CertificateTemplatePolicy $policy, private CertificateTemplateService $templates) {}

    public function index(Request $request, CertificateTemplatePageData $page): Response
    {
        $this->policy->authorize($request->user(), 'view');
        $filters = $request->validate([
            'course_id' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'], 'section' => ['nullable', 'in:academic,extended'],
        ]);

        return Inertia::render('academy/certificate/templates', $page->forPage($request->user(), $filters));
    }

    public function store(UploadTemplateRequest $request): RedirectResponse
    {
        $course = Course::query()->findOrFail($request->integer('course_id'));
        $this->policy->authorize($request->user(), 'upload', $course);

        return $this->mutate($request, $course->id, fn () => $this->templates->create($course, $request->validated(), $request->file('file')), 'Template uploaded.');
    }

    public function update(TemplateMetadataRequest $request, CertificateTemplate $template): RedirectResponse
    {
        $this->authorizeTemplate($request, $template, 'update');

        return $this->mutate($request, $template->course_id, fn () => $this->templates->update($template, $request->validated()), 'Template updated.');
    }

    public function replace(ReplaceTemplateRequest $request, CertificateTemplate $template): RedirectResponse
    {
        $this->authorizeTemplate($request, $template, 'replace');

        return $this->mutate($request, $template->course_id, fn () => $this->templates->replace($template, $request->file('file')), 'New file version uploaded.');
    }

    public function setDefault(Request $request, CertificateTemplate $template): RedirectResponse
    {
        $this->authorizeTemplate($request, $template, 'manage_default');

        return $this->mutate($request, $template->course_id, fn () => $this->templates->setDefault($template), 'Default template updated.');
    }

    public function status(TemplateStatusRequest $request, CertificateTemplate $template): RedirectResponse
    {
        $this->authorizeTemplate($request, $template, 'change_status');

        return $this->mutate($request, $template->course_id, fn () => $this->templates->status($template, $request->boolean('is_active')), 'Template status updated.');
    }

    public function destroy(Request $request, CertificateTemplate $template): RedirectResponse
    {
        $this->authorizeTemplate($request, $template, 'delete');

        return $this->mutate($request, $template->course_id, fn () => $this->templates->delete($template), 'Template deleted.');
    }

    public function view(Request $request, CertificateTemplate $template, CertificateTemplatePreviewService $previews): StreamedResponse|RedirectResponse
    {
        $this->authorizeTemplate($request, $template, 'view');
        $disk = Storage::disk('local');
        abort_unless($disk->exists($template->template_file_path), 404, 'The template file is unavailable.');
        try {
            $preview = $previews->create($template);
        } catch (Throwable $exception) {
            report($exception);
            $message = $exception instanceof ValidationException && isset($exception->errors()['preview'])
                ? $exception->errors()['preview'][0]
                : 'The browser preview could not be created. Please try again or download the original template.';

            return redirect()->route('academy.certificates.templates.index', ['course_id' => $template->course_id, 'section' => $template->category])
                ->with('error', $message);
        }

        return response()->streamDownload(function () use ($disk, $preview): void {
            try {
                $stream = $disk->readStream($preview['path']);
                if (! is_resource($stream)) {
                    throw new RuntimeException('The template preview could not be opened.');
                }
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            } finally {
                $disk->deleteDirectory($preview['directory']);
            }
        }, 'certificate-template-v'.$template->version_number.'.pdf', [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    public function preview(Request $request, CertificateTemplate $template): Response
    {
        $this->authorizeTemplate($request, $template, 'view');
        abort_unless(Storage::disk('local')->exists($template->template_file_path), 404, 'The template file is unavailable.');

        return Inertia::render('academy/certificate/preview', [
            'template' => ['id' => $template->id, 'name' => $template->name, 'version_number' => $template->version_number],
            'docxUrl' => strtolower(pathinfo($template->template_file_path, PATHINFO_EXTENSION)) === 'pdf' ? route('academy.certificates.templates.view', $template) : route('academy.certificates.templates.download', $template),
            'templateMime' => strtolower(pathinfo($template->template_file_path, PATHINFO_EXTENSION)) === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'downloadUrl' => route('academy.certificates.templates.download', $template),
            'backUrl' => route('academy.certificates.templates.index', ['course_id' => $template->course_id]),
        ]);
    }

    public function download(Request $request, CertificateTemplate $template): StreamedResponse
    {
        return $this->file($request, $template);
    }

    private function authorizeTemplate(Request $request, CertificateTemplate $template, string $action): void
    {
        abort_unless($template->course_id !== null, 404);
        $this->policy->authorize($request->user(), $action, $template->course()->firstOrFail());
    }

    private function file(Request $request, CertificateTemplate $template): StreamedResponse
    {
        $this->authorizeTemplate($request, $template, 'view');
        $disk = Storage::disk('local');
        abort_unless($disk->exists($template->template_file_path), 404, 'The template file is unavailable.');
        $pdf = strtolower(pathinfo($template->template_file_path, PATHINFO_EXTENSION)) === 'pdf';
        $headers = ['Content-Type' => $pdf ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $disk->response($template->template_file_path, 'certificate-template-v'.$template->version_number.'.'.($pdf ? 'pdf' : 'docx'), $headers, 'attachment');
    }

    private function mutate(Request $request, int $courseId, callable $operation, string $message): RedirectResponse
    {
        $section = $request->query('section') === 'extended' ? 'extended' : 'academic';
        $parameters = ['course_id' => $courseId, 'section' => $section];
        $redirect = redirect()->route('academy.certificates.templates.index', $parameters);
        try {
            $operation();
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (ModelNotFoundException $exception) {
            // A concurrently deleted record keeps the normal not-found response contract.
            throw $exception;
        } catch (QueryException $exception) {
            report($exception);

            return $redirect->withInput()->with('error', 'The template could not be saved. Refresh and try again.')->withErrors(['template' => 'A database conflict prevented this change.']);
        } catch (RuntimeException $exception) {
            report($exception);

            return $redirect->withInput()->with('error', 'The file could not be stored. Please try again.')->withErrors(['file' => 'The file operation failed.']);
        } catch (Throwable $exception) {
            report($exception);

            return $redirect->withInput()->with('error', 'The template operation failed. Please try again.')->withErrors(['template' => 'The template operation failed. Please try again.']);
        }

        return $redirect->with('success', $message);
    }
}
