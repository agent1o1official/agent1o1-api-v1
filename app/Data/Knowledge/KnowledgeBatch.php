<?php

declare(strict_types=1);

namespace App\Data\Knowledge;

/**
 * The documents one sync read, where the next sync picks up, and whether the batch is the whole source.
 *
 * A complete batch lets the sync remove documents the source no longer has.
 */
final readonly class KnowledgeBatch
{
    /**
     * @param  list<KnowledgeDocument>  $documents
     */
    public function __construct(
        public array $documents,
        public ?string $cursor = null,
        public bool $complete = false,
    ) {}
}
