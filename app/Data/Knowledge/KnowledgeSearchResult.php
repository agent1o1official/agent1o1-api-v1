<?php

declare(strict_types=1);

namespace App\Data\Knowledge;

use App\Models\Knowledge\KnowledgeSource;

/** A chunk a search found, how well it matches, and the synced source that brought it in. */
final readonly class KnowledgeSearchResult
{
    public function __construct(
        public string $id,
        public string $collection,
        public ?string $source,
        public mixed $url,
        public bool $private,
        public ?string $externalId,
        public string $text,
        public float $score,
        public ?string $knowledgeSourceId = null,
        public ?KnowledgeSource $knowledgeSource = null,
    ) {}
}
