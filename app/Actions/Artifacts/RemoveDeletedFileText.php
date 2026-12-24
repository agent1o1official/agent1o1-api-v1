<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Models\Artifacts\Artifact;
use App\Models\Knowledge\DocumentEmbedding;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/** Remove the text still indexed for agents from work that has been deleted. */
final readonly class RemoveDeletedFileText
{
    /** Remove it, counting the chunks; running it again finds nothing. */
    public function handle(): int
    {
        $indexed = fn (): Builder => DocumentEmbedding::query()->where('collection', 'like', DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'%');
        $groups = [];

        foreach ($indexed()->select(['id', 'metadata'])->lazyById(500) as $chunk) {
            $group = Cast::string($chunk->metadata['group_id'] ?? '');

            if ($group !== '') {
                $groups[$group] = true;
            }
        }

        $removed = 0;

        foreach (array_chunk(array_keys($groups), 500) as $batch) {
            $gone = array_values(array_diff($batch, Cast::strings(Artifact::query()->whereIn('group_id', $batch)->distinct()->pluck('group_id')->all())));
            $removed += Cast::int($indexed()->whereIn('metadata->group_id', $gone)->delete());
        }

        return $removed;
    }
}
