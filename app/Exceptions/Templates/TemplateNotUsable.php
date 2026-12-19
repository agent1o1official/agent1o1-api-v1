<?php

declare(strict_types=1);

namespace App\Exceptions\Templates;

use App\Exceptions\ApiException;

/** Thrown when a template can't be used as asked, such as a page template without a Playbook to run. */
final class TemplateNotUsable extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
