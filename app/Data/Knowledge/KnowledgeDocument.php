<?php

declare(strict_types=1);

namespace App\Data\Knowledge;

/** One document read from a knowledge source. */
final readonly class KnowledgeDocument
{
    public function __construct(
        public string $externalId,
        public string $title,
        public string $text,
        public ?string $url = null,
    ) {}
}
