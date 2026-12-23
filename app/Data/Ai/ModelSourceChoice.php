<?php

declare(strict_types=1);

namespace App\Data\Ai;

/** Where a workspace chose to run a model: a source's id, and whether to stay on it when it fails. */
final readonly class ModelSourceChoice
{
    public function __construct(
        public string $modelCatalogId,
        public string $source,
        public bool $strict = false,
    ) {}
}
