<?php

namespace App\Modules\Academy\Certificate\Services;

use App\Models\Academy\Certificate\CertificateTemplate;
use DOMDocument;
use DOMElement;
use DOMText;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Render a private preview copy locally without resolving student data or changing the uploaded file. */
class CertificateTemplatePreviewService
{
    public function __construct(private CertificatePdfConverter $converter) {}

    /** @return array{directory: string, path: string} */
    public function create(CertificateTemplate $template): array
    {
        if (strtolower(pathinfo($template->template_file_path, PATHINFO_EXTENSION)) === 'pdf') {
            $disk = Storage::disk('local');
            $directory = 'certificates/template-previews/'.Str::uuid();
            if (! $disk->makeDirectory($directory) || ! $disk->copy($template->template_file_path, $directory.'/template.pdf')) {
                $disk->deleteDirectory($directory);
                throw new RuntimeException('Could not prepare the PDF template preview.');
            }

            return ['directory' => $directory, 'path' => $directory.'/template.pdf'];
        }
        if ($this->converter->binary() === null) {
            throw ValidationException::withMessages(['preview' => 'Browser preview requires LibreOffice on the server. You can still download the original DOCX.']);
        }

        $disk = Storage::disk('local');
        $directory = 'certificates/template-previews/'.Str::uuid();
        try {
            if (! $disk->makeDirectory($directory) || ! $disk->copy($template->template_file_path, $directory.'/template.docx')) {
                throw new RuntimeException('Could not prepare the template preview.');
            }
            $this->trimTrailingEmptyParagraphs($disk->path($directory.'/template.docx'));
            $this->converter->convert($disk->path($directory.'/template.docx'));
            $path = $directory.'/template.pdf';
            if (! $disk->exists($path)) {
                throw new RuntimeException('The template preview was not created.');
            }

            return ['directory' => $directory, 'path' => $path];
        } catch (Throwable $exception) {
            $disk->deleteDirectory($directory);
            throw $exception;
        }
    }

    public function trimTrailingEmptyParagraphs(string $copy): void
    {
        $zip = new ZipArchive;
        if ($zip->open($copy) !== true) {
            throw new RuntimeException('The template preview copy could not be opened.');
        }
        try {
            $xml = $zip->getFromName('word/document.xml');
            $document = new DOMDocument;
            if ($xml === false || stripos($xml, '<!DOCTYPE') !== false || ! @$document->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException('The template preview document could not be read.');
            }
            $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', $namespace);
            $bodies = $xpath->query('/w:document/w:body');
            $body = $bodies === false ? null : $bodies->item(0);
            if (! $body instanceof DOMElement) {
                throw new RuntimeException('The template preview body could not be read.');
            }
            $removed = false;
            // Empty trailing Word paragraphs can overflow onto an otherwise blank PDF page.
            // Clean only the disposable preview copy; retain layout sections and any visible/field content.
            for ($node = $body->lastChild; $node !== null; $node = $previous) {
                $previous = $node->previousSibling;
                if ($node instanceof DOMText && trim($node->textContent) === '') {
                    continue;
                }
                if ($node instanceof DOMElement && $node->namespaceURI === $namespace && $node->localName === 'sectPr') {
                    continue;
                }
                if (! $node instanceof DOMElement || $node->namespaceURI !== $namespace || $node->localName !== 'p') {
                    break;
                }
                $content = $xpath->query('.//w:t[normalize-space(.) != ""] | .//w:drawing | .//w:pict | .//w:object | .//w:sym | .//w:fldChar | .//w:instrText | .//w:footnoteReference | .//w:endnoteReference | .//w:sectPr | .//w:pBdr | .//w:shd | .//w:bookmarkStart | .//w:bookmarkEnd | .//w:commentReference | .//*[namespace-uri() != "'.$namespace.'"]', $node);
                if ($content === false || $content->length > 0) {
                    break;
                }
                $body->removeChild($node);
                $removed = true;
            }
            if ($removed) {
                $updated = $document->saveXML();
                if ($updated === false || ! $zip->addFromString('word/document.xml', $updated)) {
                    throw new RuntimeException('The template preview copy could not be prepared.');
                }
            }
        } finally {
            $zip->close();
        }
    }
}
