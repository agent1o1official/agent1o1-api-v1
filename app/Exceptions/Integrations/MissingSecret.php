<?php

declare(strict_types=1);

namespace App\Exceptions\Integrations;

use RuntimeException;

/** Thrown when a step references a secret the workspace doesn't have. */
final class MissingSecret extends RuntimeException
{
    /**
     * @param  list<string>  $keys
     */
    public function __construct(public readonly array $keys)
    {
        parent::__construct(count($keys) === 1 ? "No secret named {$keys[0]} exists in this workspace." : 'No secrets named '.implode(', ', $keys).' exist in this workspace.');
    }
}
