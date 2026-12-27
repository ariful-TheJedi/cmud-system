<?php

namespace App\Modules\Academy\Certificate\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Convert Word documents locally, with an isolated profile for each request. */
class CertificatePdfConverter
{
    public function binary(): ?string
    {
        $configured = config('certificates.libreoffice_binary');
        if (is_string($configured) && is_file($configured)) {
            return $configured;
        }
        foreach (['C:/Program Files/LibreOffice/program/soffice.com', 'C:/Program Files/LibreOffice/program/soffice.exe'] as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return (new ExecutableFinder)->find('soffice') ?? (new ExecutableFinder)->find('libreoffice');
    }

    public function convert(string $docx): string
    {
        $binary = $this->binary();
        if ($binary === null) {
            throw ValidationException::withMessages(['format' => 'PDF conversion requires LibreOffice on the server. You can download the filled Word document meanwhile.']);
        }

        $directory = dirname($docx);
        // LibreOffice creates deeply nested profile files; use a short path on Windows.
        $profile = sys_get_temp_dir().'/cmud-lo-'.Str::random(12);
        File::ensureDirectoryExists($profile);
        $profileUri = 'file://'.(str_starts_with(str_replace('\\', '/', $profile), '/') ? '' : '/').str_replace(' ', '%20', str_replace('\\', '/', $profile));
        try {
            // Array arguments avoid shell interpolation of file names or executable paths.
            $process = new Process([$binary, '-env:UserInstallation='.$profileUri, '--headless', '--nologo', '--nodefault', '--norestore', '--convert-to', 'pdf:writer_pdf_Export', '--outdir', $directory, $docx]);
            // Rendering documents needs no GPU. Avoid OpenCL driver initialization
            // and give the web-server subprocess an explicitly writable temp path.
            $process->setEnv(['SAL_DISABLE_OPENCL' => '1', 'SAL_DISABLEGL' => '1', 'TEMP' => $profile, 'TMP' => $profile, 'TMPDIR' => $profile]);
            $process->setTimeout((float) config('certificates.conversion_timeout', 90));
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                throw ValidationException::withMessages(['format' => 'PDF conversion took too long. Try again or download the filled Word document.']);
            }
            $pdf = $directory.'/'.pathinfo($docx, PATHINFO_FILENAME).'.pdf';
            if (! $process->isSuccessful() || ! is_file($pdf) || file_get_contents($pdf, false, null, 0, 5) !== '%PDF-') {
                Log::warning('Certificate PDF conversion failed.', ['exit_code' => $process->getExitCode(), 'output' => $process->getOutput(), 'error' => $process->getErrorOutput()]);
                throw ValidationException::withMessages(['format' => 'The Word document could not be converted to PDF. Check the template or download the filled Word document.']);
            }

            return $pdf;
        } finally {
            // Only this conversion's generated profile is removed.
            File::deleteDirectory($profile);
        }
    }
}
