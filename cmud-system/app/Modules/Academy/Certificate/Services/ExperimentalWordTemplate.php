<?php

namespace App\Modules\Academy\Certificate\Services;

use PhpOffice\PhpWord\TemplateProcessor;

/** Accept single-brace placeholders, including words split across Word formatting runs. */
class ExperimentalWordTemplate extends TemplateProcessor
{
    protected function savePartWithRels($fileName, $xml): void
    {
        // Settings are optional in DOCX. PHPWord otherwise inserts an empty XML part
        // into minimal templates, making the generated package invalid for readers.
        if ($fileName === $this->getSettingsPartName() && $xml === '') {
            return;
        }

        parent::savePartWithRels($fileName, $xml);
    }

    protected function fixBrokenMacros($documentPart)
    {
        // Normalize {student_name} to PHPWord's syntax before its broken-run repair.
        $documentPart = preg_replace_callback('/(?<!\$)\{/', fn (): string => '${', $documentPart);

        return parent::fixBrokenMacros($documentPart);
    }
}
