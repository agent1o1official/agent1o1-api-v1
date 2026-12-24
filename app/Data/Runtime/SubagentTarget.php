<?php

declare(strict_types=1);

namespace App\Data\Runtime;

/** Someone a session may hand a task to: a name the model picks, what it is good at, and the host its own session runs on. */
final readonly class SubagentTarget
{
    public function __construct(
        public string $name,
        public string $description,
        public string $host,
        public ?string $hostId = null,
    ) {}
}
