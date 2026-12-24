<?php

declare(strict_types=1);

namespace App\Services\Integrations\Templates;

/**
 * The only template syntax there is: a path into the run's data between double braces, never code.
 *
 * Anything outside the allowed characters never matches, so it stays literal text.
 */
final class SafePattern
{
    /** A value that is exactly one expression, resolving to the raw typed value. */
    public const string WHOLE = '/^\s*\{\{\s*([a-zA-Z0-9_.\[\]]+)\s*\}\}\s*$/';

    /** Expressions inside a larger string, each replaced by its text. */
    public const string EMBEDDED = '/\{\{\s*([a-zA-Z0-9_.\[\]]*)\s*\}\}/';
}
