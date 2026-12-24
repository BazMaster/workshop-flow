<?php

declare(strict_types=1);

namespace App\Workshop;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * PostgreSQL cannot keep a null byte in a text: the driver cuts the text there without an error.
 */
final class RefuseNullBytes
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach (Arr::dot($request->input()) as $field => $value) {
            if (is_string($value) && str_contains($value, "\0")) {
                throw ValidationException::withMessages([$field => 'The text contains a character that cannot be saved.']);
            }
        }

        return $next($request);
    }
}
