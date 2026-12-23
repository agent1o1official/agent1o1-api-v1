<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Models\Artifacts\Artifact;
use Illuminate\Database\Eloquent\Builder;

/** Remember the chat that files were sent in, so the library can lead back to it. */
final readonly class LinkFilesToSession
{
    /**
     * Link the files the sender or a customer uploaded; one that already came from a chat keeps it.
     *
     * @param  list<string>  $artifactIds
     */
    public function handle(string $workspaceId, string $sessionId, ?string $senderId, array $artifactIds): void
    {
        if ($artifactIds === []) {
            return;
        }

        Artifact::query()
            ->whereKey($artifactIds)
            ->where('workspace_id', $workspaceId)
            ->where(fn (Builder $query): Builder => $query->whereNull('created_by')->when($senderId !== null, fn (Builder $either): Builder => $either->orWhere('created_by', $senderId)))
            ->whereNull('session_id')
            ->update(['session_id' => $sessionId]);
    }
}
