<?php

namespace App\Modules\Academy\Certificate\Services;

use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/** Find literal placeholder text in text-based PDF templates and retain its printed position. */
class PdfPlaceholderLocator
{
    /** @return list<array{key: string, page: int, x_pt: float, y_pt: float, width_pt: float, font_size: float, font_name: string, locations: list<array{page: int, x_pt: float, y_pt: float, width_pt: float, font_size: float, font_name: string}>}> */
    public function locate(string $path): array
    {
        try {
            $config = new Config;
            $config->setDataTmFontInfoHasToBeIncluded(true);
            $document = (new Parser([], $config))->parseFile($path);
            $found = [];
            foreach ($document->getPages() as $pageIndex => $page) {
                foreach ($page->getDataTm() as $item) {
                    [$matrix, $text] = $item;
                    if (! preg_match_all('/\$\{([a-z][a-z0-9_]*)\}|\{([a-z][a-z0-9_]*)\}/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
                        continue;
                    }
                    foreach ($matches[0] as $index => [$token, $offset]) {
                        $key = strtolower($matches[1][$index][0] !== '' ? $matches[1][$index][0] : $matches[2][$index][0]);
                        $fontSize = isset($item[3]) && is_numeric($item[3]) ? (float) $item[3] : 12.0;
                        $font = isset($item[2]) ? $page->getFont((string) $item[2]) : null;
                        $fontName = $font?->getName() ?? '';
                        $prefixLength = mb_strlen(substr($text, 0, $offset));
                        $prefixWidth = $prefixLength > 0 ? $font?->calculateTextWidth(mb_substr($text, 0, $prefixLength)) : 0;
                        $tokenWidth = $font?->calculateTextWidth($token);
                        $condensed = str_contains(strtolower($fontName), 'condensed') || str_contains(strtolower($fontName), 'narrow') || str_contains(strtolower($fontName), 'agency fb');
                        $estimatedWidth = $fontSize * mb_strlen($token) * ($condensed ? 0.37 : 0.52);
                        $measuredWidth = is_numeric($tokenWidth) && $tokenWidth > ($fontSize * 3) ? $tokenWidth * $fontSize / 1000 : $estimatedWidth;
                        $location = [
                            'page' => $pageIndex + 1,
                            'x_pt' => round((float) $matrix[4] + (($prefixWidth ?? 0) * $fontSize / 1000), 2),
                            'y_pt' => round((float) $matrix[5], 2),
                            'width_pt' => round($measuredWidth, 2),
                            'font_size' => $fontSize,
                            'font_name' => $fontName,
                        ];
                        $found[$key] ??= ['key' => $key, ...$location, 'locations' => []];
                        $found[$key]['locations'][] = $location;
                    }
                }
            }
            if ($found === []) {
                throw ValidationException::withMessages(['file' => 'This PDF has no readable text placeholders. Add text such as {student_name} in a PDF editor and upload it again. Scanned or flattened placeholder text cannot be detected.']);
            }

            return array_values($found);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'The PDF placeholders could not be read. Upload a standard, unencrypted PDF with selectable placeholder text.']);
        }
    }
}
