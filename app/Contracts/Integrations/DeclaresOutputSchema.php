<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

/** A node that says what its output looks like, so later steps can pick fields from it. */
interface DeclaresOutputSchema
{
    /**
     * Get the JSON schema of its output.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array;
}
