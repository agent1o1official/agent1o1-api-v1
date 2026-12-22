<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Enums\Artifacts\ArtifactAccess;
use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use App\Models\Knowledge\DocumentEmbedding;
use Illuminate\Support\Facades\DB;

/**
 * Delete a piece of work, every version, ending its sharing and removing its text from agents' search.
 */
final readonly class DeleteArtifact
{
    /**
     * Delete it.
     */
    public function handle(Artifact $artifact): void
    {
        DB::transaction(function () use ($artifact): void {
            // A conversation can bring deleted work back by making the same file again, so it must come back private.
            ArtifactShare::query()->where('group_id', $artifact->group_id)->delete();
            Artifact::query()->where('group_id', $artifact->group_id)->update(['access' => ArtifactAccess::Restricted]);
            Artifact::query()->where('group_id', $artifact->group_id)->delete();

            DocumentEmbedding::query()
                ->where('workspace_id', $artifact->workspace_id)
                ->where('collection', 'like', DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'%')
                ->where('metadata->group_id', $artifact->group_id)
                ->delete();
        });
    }
}
