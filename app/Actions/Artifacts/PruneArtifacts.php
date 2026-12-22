<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Enums\Artifacts\ArtifactAccess;
use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use App\Models\Channels\ChannelConversation;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Remove for good what has been deleted longer than the retention period: rows and stored bytes.
 *
 * Visitors' files of a chat page that was disconnected are deleted first, so
 * their retention period starts then. Files a member has shared or opened to
 * the workspace are kept.
 */
final readonly class PruneArtifacts
{
    /**
     * Create a new action instance.
     */
    public function __construct(private DeleteArtifact $delete) {}

    /** Prune what was deleted more than the given days ago, counting the files removed. */
    public function handle(int $days): int
    {
        if ($days < 1) {
            return 0;
        }

        $cutoff = now()->subDays($days);
        $this->deleteOrphanedVisitorFiles();

        return $this->purgeDeleted($cutoff) + $this->purgeFilesWithoutWorkspace($cutoff);
    }

    /** Delete the visitors' files whose conversation went with its disconnected chat page. */
    private function deleteOrphanedVisitorFiles(): void
    {
        $orphaned = Artifact::query()
            ->where('subject_type', new ChannelConversation()->getMorphClass())
            ->whereNotNull('metadata->chat_page')
            ->whereNull('created_by')
            ->where('access', ArtifactAccess::Restricted)
            ->whereNotIn('group_id', ArtifactShare::query()->select('group_id'))
            ->whereNotIn('subject_id', ChannelConversation::query()->select('id'));

        foreach ($orphaned->lazyById(200) as $artifact) {
            $this->delete->handle($artifact);
        }
    }

    /** Remove the rows and bytes of work, and of deleted workspaces, past the retention period. */
    private function purgeDeleted(CarbonInterface $cutoff): int
    {
        $expired = fn (): Builder => Artifact::withTrashed()->where(fn (Builder $query): Builder => $query
            ->where('deleted_at', '<', $cutoff)
            ->orWhereIn('workspace_id', Workspace::onlyTrashed()->where('deleted_at', '<', $cutoff)->select('id')));
        $purged = 0;

        foreach ($expired()->lazyById(200) as $artifact) {
            try {
                $purged += DB::transaction(function () use ($artifact, $expired): int {
                    // Checked again with the row locked, as work made again meanwhile is restored.
                    if ($expired()->whereKey($artifact->id)->forceDelete() === 0) {
                        return 0;
                    }

                    $disk = Storage::disk($artifact->disk);

                    if (! $disk->delete($artifact->path) && $disk->exists($artifact->path)) {
                        throw new RuntimeException("Could not delete [{$artifact->path}].");
                    }

                    if (! Artifact::withTrashed()->where('group_id', $artifact->group_id)->exists()) {
                        ArtifactShare::query()->where('group_id', $artifact->group_id)->delete();
                        DocumentEmbedding::query()->where('workspace_id', $artifact->workspace_id)->where('collection', 'like', DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'%')->where('metadata->group_id', $artifact->group_id)->delete();
                    }

                    return 1;
                });
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $purged;
    }

    /**
     * Remove the bytes left by workspaces that no longer exist at all, as deleting an account removes its workspaces' rows.
     *
     * With nothing left to say when that happened, a file's own age counts.
     */
    private function purgeFilesWithoutWorkspace(CarbonInterface $cutoff): int
    {
        $disk = Storage::disk(config()->string('artifacts.disk'));
        $purged = 0;

        foreach ($disk->directories('artifacts') as $directory) {
            $workspaceId = basename($directory);

            if (! Str::isUuid($workspaceId) || Workspace::withTrashed()->whereKey($workspaceId)->exists()) {
                continue;
            }

            foreach ($disk->allFiles($directory) as $path) {
                if ($disk->lastModified($path) < $cutoff->getTimestamp() && $disk->delete($path)) {
                    $purged++;
                }
            }
        }

        return $purged;
    }
}
