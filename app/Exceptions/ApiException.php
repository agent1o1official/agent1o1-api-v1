<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

/** An error an area raises on purpose, shown to API callers in the usual envelope with its own status. */
abstract class ApiException extends Exception
{
    /** Get the HTTP status to answer with. */
    abstract public function status(): int;

    /**
     * Get details to answer with beside the message, if any.
     *
     * @return ?array<string, mixed>
     */
    public function errors(): ?array
    {
        return null;
    }

    /**
     * Get headers to answer with, such as Retry-After.
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [];
    }
}
