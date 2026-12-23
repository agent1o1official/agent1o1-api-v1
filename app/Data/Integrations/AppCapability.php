<?php

declare(strict_types=1);

namespace App\Data\Integrations;

/** An event of an app that starts a flow, or an action a step can do with it, and any flag an admin put on it. */
final readonly class AppCapability
{
    public function __construct(
        public string $type,
        public string $name,
        public string $description,
        public ?string $flag = null,
        public ?string $flagNote = null,
    ) {}
}
