<?php

declare(strict_types=1);

namespace App\Files;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Checks the size, the extension and the real content of an uploaded file.
 */
final class AllowedFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $types = config()->array('workshop.files.types');
        $megabytes = intdiv(config()->integer('workshop.files.max_bytes'), 1024 * 1024);

        if (! $value instanceof UploadedFile) {
            $fail('Choose a file.');

            return;
        }

        if (! $value->isValid() || $value->getSize() > config()->integer('workshop.files.max_bytes')) {
            $fail("The file could not be uploaded. The limit is {$megabytes} MB.");

            return;
        }

        $allowed = $types[strtolower($value->getClientOriginalExtension())] ?? null;

        if ($allowed === null) {
            $fail('This type of file is not allowed. Use: '.implode(', ', array_keys($types)).'.');

            return;
        }

        // getMimeType() looks into the file. The type sent by the browser is not trusted.
        if (! in_array($value->getMimeType(), $allowed, true)) {
            $fail('The content of the file does not match its extension.');
        }
    }
}
