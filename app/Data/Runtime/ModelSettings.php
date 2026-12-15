<?php

declare(strict_types=1);

namespace App\Data\Runtime;

use App\Enums\Ai\ModelEffort;

/** How a host wants its sessions' model run: its temperature, and whether it may search or read the web, and how much thought it puts in. */
final readonly class ModelSettings
{
    public function __construct(
        public ?float $temperature = null,
        public bool $webSearch = false,
        public bool $webFetch = false,
        public ?ModelEffort $effort = null,
    ) {}
}
