<?php

namespace App\Modules\Academy\Certificate\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Throwable;

/** Import an uploaded PDF and overlay configured values onto a private generated copy. */
class CertificatePdfTemplateRenderer
{
    /**
     * @param  array<string, string>  $values
     * @param  list<array<string, mixed>>  $definitions
     */
    public function render(string $source, string $target, array $values, array $definitions): void
    {
        $tempDir = dirname($target).'/.mpdf-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($tempDir);

        try {
            $config = (new ConfigVariables)->getDefaults();
            $fontConfig = (new FontVariables)->getDefaults();
            $pdf = new Mpdf([
                'mode' => 'utf-8',
                'tempDir' => $tempDir,
                'fontDir' => [...$config['fontDir'], resource_path('fonts/certificates')],
                'fontdata' => $fontConfig['fontdata'] + ['agencyfb' => ['R' => 'agencyr.ttf', 'B' => 'agencyb.ttf']],
                'default_font' => 'agencyfb',
            ]);
            $pageCount = $pdf->setSourceFile($source);

            for ($page = 1; $page <= $pageCount; $page++) {
                $template = $pdf->importPage($page);
                $size = $pdf->getTemplateSize($template);
                if (! is_array($size)) {
                    throw new \RuntimeException('Unable to read imported PDF page dimensions.');
                }
                $pdf->AddPageByArray(['orientation' => $size['orientation'], 'sheet-size' => [$size['width'], $size['height']]]);
                $pdf->useTemplate($template);

                foreach ($definitions as $definition) {
                    $key = (string) ($definition['key'] ?? '');
                    $value = (string) ($values[$key] ?? '');
                    if ($value === '') {
                        continue;
                    }

                    $locations = isset($definition['x_cm'], $definition['y_cm'])
                        ? [['page' => $definition['page'] ?? 1, 'x_cm' => $definition['x_cm'], 'y_cm' => $definition['y_cm'], 'width_cm' => $definition['width_cm'] ?? null, 'width_mm' => $definition['width_mm'] ?? null, 'height_mm' => $definition['height_mm'] ?? null]]
                        : ($definition['locations'] ?? [$definition]);
                    foreach ($locations as $location) {
                        if ((int) ($location['page'] ?? 0) !== $page) {
                            continue;
                        }

                        $this->writeValue($pdf, $value, $location, $definition, $size['width'], $size['height']);
                    }
                }
            }

            File::ensureDirectoryExists(dirname($target));
            $pdf->Output($target, 'F');
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['file' => 'This PDF could not be used as a template. Check that it is a standard, unencrypted PDF.']);
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    /**
     * @param  array<string, mixed>  $location
     * @param  array<string, mixed>  $definition
     */
    private function writeValue(Mpdf $pdf, string $value, array $location, array $definition, float $pageWidth, float $pageHeight): void
    {
        $fontSize = isset($definition['font_size_px'])
            ? (float) $definition['font_size_px'] * 0.75
            : (float) ($definition['font_size'] ?? $location['font_size'] ?? 9.75);
        $font = strtolower((string) ($definition['font_family'] ?? 'agencyfb'));
        if (! in_array($font, ['agencyfb', 'dejavusans', 'dejavuserif', 'freesans', 'freeserif'], true)) {
            $font = 'agencyfb';
        }
        $bold = (bool) ($definition['bold'] ?? true);
        $requestedAlign = $definition['align'] ?? 'left';
        $align = in_array($requestedAlign, ['left', 'center', 'right'], true) ? $requestedAlign : 'left';
        $color = strtoupper((string) ($definition['color'] ?? '#000000'));
        if (! preg_match('/^#[0-9A-F]{6}$/', $color)) {
            $color = '#000000';
        }

        $x = isset($location['x_cm']) ? (float) $location['x_cm'] * 10 : (float) ($location['x_pt'] ?? 0) * 25.4 / 72;
        $top = isset($location['y_cm']) ? (float) $location['y_cm'] * 10 : max(0, $pageHeight - ((float) ($location['y_pt'] ?? 0) * 25.4 / 72) - $fontSize * 25.4 / 72 * 1.1);
        $widthCm = $definition['width_cm'] ?? $location['width_cm'] ?? null;
        $width = $widthCm !== null
            ? (float) $widthCm * 10.0
            : (float) ($definition['width_mm'] ?? ((float) ($location['width_pt'] ?? 0) * 25.4 / 72));
        if ($width <= 0) {
            $width = max(40, $pageWidth - $x - 8);
        }
        $height = (float) ($definition['height_mm'] ?? max(10, $fontSize * 25.4 / 72 * (substr_count($value, "\n") + 1) * 1.6));
        $multiline = (bool) ($definition['multiline'] ?? false);
        if (! $multiline) {
            $pdf->SetFont($font, $bold ? 'B' : '', $fontSize);
            $rgb = sscanf($color, '#%02x%02x%02x');
            $pdf->SetTextColor($rgb[0] ?? 0, $rgb[1] ?? 0, $rgb[2] ?? 0);
            $textWidth = $pdf->GetStringWidth($value);
            if ($textWidth > $width && $textWidth > 0) {
                $fitSize = $fontSize * $width / $textWidth;
                if ($fitSize < 5) {
                    throw ValidationException::withMessages(['file' => 'A placeholder value is too long for its configured text box. Increase its width or reduce its font size.']);
                }
                $fontSize = $fitSize;
                $pdf->SetFont($font, $bold ? 'B' : '', $fontSize);
                $textWidth = $pdf->GetStringWidth($value);
            }
            $textX = match ($align) {
                'center' => $x + max(0, ($width - $textWidth) / 2),
                'right' => $x + max(0, $width - $textWidth),
                default => $x,
            };
            // Manual Y is the top edge in cm; mPDF Text() expects a baseline.
            $pdf->Text($textX, $top + $fontSize * 25.4 / 72 * 0.8, $value);

            return;
        }
        $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escaped = nl2br($escaped, false);
        $style = sprintf('font-family:%s;font-size:%spt;color:%s;font-weight:%s;text-align:%s;line-height:1.2;', $font, $fontSize, $color, $bold ? 'bold' : 'normal', $align);
        $html = '<div style="'.$style.'">'.$escaped.'</div>';
        $pdf->WriteFixedPosHTML($html, $x, $top, $width, $height, 'hidden');
    }
}
