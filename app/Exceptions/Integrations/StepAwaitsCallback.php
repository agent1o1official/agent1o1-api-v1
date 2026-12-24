<?php

declare(strict_types=1);

namespace App\Exceptions\Integrations;

use RuntimeException;

/**
 * Thrown by a node that started work finishing elsewhere, such as an agent answering in its own job: the step waits until that work settles it.
 *
 * Its output, which says what it waits for, is kept on the step meanwhile.
 */
final class StepAwaitsCallback extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $waitingOn
     */
    public function __construct(public readonly array $waitingOn, public readonly ?int $timeoutSeconds = null)
    {
        parent::__construct('The step waits for work that finishes elsewhere.');
    }
}
