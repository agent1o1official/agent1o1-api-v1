<?php

declare(strict_types=1);

namespace App\Data\Runtime;

use App\Data\Ai\SourcePreference;
use App\Enums\Ai\ModelEffort;

/** How a host wants its sessions' model run: its temperature, and whether it may search or read the web, how much thought and text it puts in, where it runs, and the provider and model to run on directly when the catalogue has no such model. */
final readonly class ModelSettings
{
    public function __construct(
        public ?float $temperature = null,
        public bool $webSearch = false,
        public bool $webFetch = false,
        public ?ModelEffort $effort = null,
        public ?int $maxTokens = null,
        public ?int $maxSteps = null,
        public ?float $topP = null,
        public ?SourcePreference $source = null,
        public ?string $provider = null,
        public ?string $providerModel = null,
    ) {}
}
