<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Models\Knowledge\KnowledgeSource;

/** Remove a knowledge source and its documents. */
final readonly class DeleteKnowledgeSource
{
    /** Remove it. */
    public function handle(KnowledgeSource $source): void
    {
        $source->delete();
    }
}
