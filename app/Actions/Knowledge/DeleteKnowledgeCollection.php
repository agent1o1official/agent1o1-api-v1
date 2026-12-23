<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;

/** Remove a collection of knowledge: one member's own chunks in it, or the shared ones. */
final readonly class DeleteKnowledgeCollection
{
    /** Remove them, and get how many there were. */
    public function handle(Workspace $workspace, string $collection, ?User $owner = null): int
    {
        $deleted = DocumentEmbedding::query()
            ->where('workspace_id', $workspace->id)
            ->where('collection', $collection)
            ->when($owner, fn (Builder $query, User $owner): Builder => $query->where('owner_id', $owner->id), fn (Builder $query): Builder => $query->shared())
            ->delete();

        return is_int($deleted) ? $deleted : 0;
    }
}
