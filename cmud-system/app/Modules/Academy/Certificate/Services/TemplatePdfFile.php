<?php

namespace App\Modules\Academy\Certificate\Services;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** Reject malformed or oversized PDF packages before private storage. */
class TemplatePdfFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || file_get_contents($value->getPathname(), false, null, 0, 5) !== '%PDF-') {
            $fail('Upload a valid PDF document.');
        }
    }
}
