<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Contracts\Artifacts\HoldsFiles;
use App\Data\Artifacts\PruneReport;
use App\Enums\Artifacts\ArtifactAccess;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Remove for good what has been deleted longer than the retention period: rows and stored bytes.
 *
 * Customers' files from a channel that was disconnected are deleted first, so
 * their retention period starts then. Files a member made a version of, shared
 * or opened to the workspace are kept, as are files a message still names.
 */
final readonly class PruneArtifacts
{
    /**
     * Create a new action instance.
     *
     * @param  iterable<HoldsFiles>  $holders
     */
    public function __construct(
        private DeleteArtifact $delete,
        #[Tag(HoldsFiles::class)]
        private iterable $holders,
    ) {}

    /** Prune what was deleted more than the given days ago; a dry run only counts. */
    public function handle(int $days, bool $dryRun = false): PruneReport
    {
        if ($days < 1) {
            return new PruneReport;
        }

        $cutoff = now()->subDays($days);
        [$orphaned, $stillNamed] = $this->deleteOrphanedCustomerFiles($dryRun);

        return new PruneReport(
            orphaned: $orphaned,
            stillNamed: $stillNamed,
            purged: $this->purgeDeleted($cutoff, $dryRun),
            withoutWorkspace: $this->purgeFilesWithoutWorkspace($cutoff, $dryRun),
            inbox: $this->purgeInbox($cutoff, $dryRun),
        );
    }

    /**
     * Delete customers' files whose conversation went with its disconnected channel.
     *
     * @return array{int, int} how many were deleted, and how many a message still names
     */
    private function deleteOrphanedCustomerFiles(bool $dryRun): array
    {
        $orphaned = Artifact::query()
            ->where('subject_type', new ChannelConversation()->getMorphClass())
            ->where(fn (Builder $query): Builder => $query->whereNotNull('metadata->chat_page')->orWhereNotNull('metadata->channel'))
            ->whereNull('created_by')
            ->where('access', ArtifactAccess::Restricted)
            // A file stored moments ago may not have reached its message yet.
            ->where('created_at', '<', now()->subDay())
            ->whereNotIn('group_id', ArtifactShare::query()->select('group_id'))
            ->whereNotIn('group_id', Artifact::query()->select('group_id')->whereNotNull('created_by'))
            ->whereNotIn('subject_id', ChannelConversation::query()->select('id'));
        $deleted = 0;
        $stillNamed = 0;

        $orphaned->chunkById(100, function (Collection $files) use ($dryRun, &$deleted, &$stillNamed): void {
            $ids = array_values(Cast::strings($files->modelKeys()));
            $named = [];

            foreach ($this->holders as $holder) {
                $named = [...$named, ...$holder->stillNamed($ids)];
            }

            foreach ($files as $file) {
                if (in_array($file->id, $named, true)) {
                    $stillNamed++;

                    continue;
                }

                if (! $dryRun) {
                    $this->delete->handle($file);
                }

                $deleted++;
            }
        });

        return [$deleted, $stillNamed];
    }

    /** Remove the rows and bytes of work, and of deleted workspaces, past the retention period. */
    private function purgeDeleted(CarbonInterface $cutoff, bool $dryRun): int
    {
        $expired = fn (): Builder => Artifact::withTrashed()->where(fn (Builder $query): Builder => $query
            ->where('deleted_at', '<', $cutoff)
            ->orWhereIn('workspace_id', Workspace::onlyTrashed()->where('deleted_at', '<', $cutoff)->select('id')));
        $purged = 0;

        if ($dryRun) {
            return $expired()->count();
        }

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
    private function purgeFilesWithoutWorkspace(CarbonInterface $cutoff, bool $dryRun): int
    {
        $disk = Storage::disk(config()->string('artifacts.disk'));
        $purged = 0;

        foreach ($disk->directories('artifacts') as $directory) {
            $workspaceId = basename($directory);

            if (! Str::isUuid($workspaceId) || Workspace::withTrashed()->whereKey($workspaceId)->exists()) {
                continue;
            }

            foreach ($disk->allFiles($directory) as $path) {
                if ($disk->lastModified($path) < $cutoff->getTimestamp() && ($dryRun || $disk->delete($path))) {
                    $purged++;
                }
            }
        }

        return $purged;
    }

    /**
     * Remove files that came with channel messages and were left behind, keeping those of a message still waiting to be read.
     *
     * Such a file is stored right after its message is logged, and the job
     * reading it, queued or failed and retried, only reads it while that
     * message is still marked received.
     */
    private function purgeInbox(CarbonInterface $cutoff, bool $dryRun): int
    {
        $disk = Storage::disk(config()->string('artifacts.disk'));
        $purged = 0;

        foreach ($disk->allFiles('channel-inbox') as $path) {
            $storedAt = $disk->lastModified($path);

            if ($storedAt >= $cutoff->getTimestamp()) {
                continue;
            }

            $stored = CarbonImmutable::createFromTimestamp($storedAt, config()->string('app.timezone'));
            $waiting = ChannelMessage::query()
                ->where('direction', MessageDirection::Inbound)
                ->where('status', ChannelMessageStatus::Received)
                ->whereBetween('created_at', [$stored->subMinutes(10), $stored->addMinute()])
                ->exists();

            if (! $waiting && ($dryRun || $disk->delete($path))) {
                $purged++;
            }
        }

        return $purged;
    }
}
