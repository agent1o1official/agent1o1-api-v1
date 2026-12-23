<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Models\Knowledge\DocumentEmbedding;

/** Remove one chunk of a workspace's knowledge. */
final readonly class DeleteKnowledgeChunk
{
    /** Remove it. */
    public function handle(DocumentEmbedding $chunk): void
    {
        $chunk->delete();
    }
}
