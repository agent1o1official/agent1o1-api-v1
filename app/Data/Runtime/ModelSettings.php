<?php

declare(strict_types=1);

namespace App\Data\Runtime;

/** How a host wants its sessions' model run: its temperature, and whether the provider may search or read the web for it. */
final readonly class ModelSettings
{
    public function __construct(
        public ?float $temperature = null,
        public bool $webSearch = false,
        public bool $webFetch = false,
    ) {}
}
