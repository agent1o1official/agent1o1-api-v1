<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use RuntimeException;

/** Thrown when a step's settings, once filled from earlier steps, aren't what its node takes. */
final class InvalidNodeInput extends RuntimeException
{
    /**
     * @param  list<string>  $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('This step got input it can\'t use: '.implode(' ', $problems));
    }
}
