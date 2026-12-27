<?php

namespace App\Modules\Academy\Certificate\Services;

use Closure;
use DOMDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/** Inspect the DOCX package without resolving tokens or changing the uploaded bytes. */
class TemplateDocxFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $zip = new ZipArchive;
        if (! $value instanceof UploadedFile || $zip->open($value->getPathname()) !== true) {
            $fail('Upload a valid DOCX document.');

            return;
        }
        try {
            $valid = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false;
            $size = 0;
            if ($zip->numFiles > 2000) {
                $valid = false;
            }
            for ($i = 0; $valid && $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) {
                    $valid = false;
                    break;
                }
                $size += $entry['size'];
                $name = strtolower(str_replace('\\', '/', $entry['name']));
                if ($size > 30 * 1024 * 1024 || str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, 'vbaproject')) {
                    $valid = false;
                    break;
                }
                if (str_ends_with($name, '.rels') && preg_match('/TargetMode\s*=\s*["\']External["\']/i', $zip->getFromIndex($i) ?: '')) {
                    $valid = false;
                }
            }
            if ($valid) {
                $types = $zip->getFromName('[Content_Types].xml') ?: '';
                $document = $zip->getFromName('word/document.xml') ?: '';
                $valid = str_contains($types, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml')
                    && $this->validXml($types, 'Types') && $this->validXml($document, 'document');
            }
            if (! $valid) {
                $fail('Use a standard DOCX document without macros or external links, with expanded contents under 30 MB.');
            }
        } finally {
            $zip->close();
        }
    }

    private function validXml(string $xml, string $root): bool
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return false;
        }
        $document = new DOMDocument;

        return @$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            && $document->documentElement?->localName === $root;
    }
}
