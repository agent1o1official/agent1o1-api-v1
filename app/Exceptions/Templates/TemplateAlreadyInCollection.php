<?php

declare(strict_types=1);

namespace App\Exceptions\Templates;

use App\Exceptions\ApiException;

/** Thrown when adding a template to a collection that already has it. */
final class TemplateAlreadyInCollection extends ApiException
{
    public function __construct()
    {
        parent::__construct('That template is already in the collection.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
