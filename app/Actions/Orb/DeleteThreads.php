<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Actions\Runtime\CloseSessionWork;
use App\Enums\Orb\ThreadKind;
use App\Models\Artifacts\Artifact;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Delete chats with Orb and what hangs on them: pending decisions are withdrawn and running work cancelled while their chat still exists, and what a private chat was sent goes with it.
 */
final readonly class DeleteThreads
{
    /**
     * Create a new action instance.
     */
    public function __construct(private CloseSessionWork $closeWork) {}

    /**
     * Delete the threads, getting how many went.
     *
     * @param  Builder<Thread>  $threads
     */
    public function handle(Builder $threads): int
    {
        $ids = (clone $threads)->pluck('id')->all();
        $privateIds = Cast::strings((clone $threads)->where('kind', ThreadKind::Private)->pluck('id')->all());
        $sessionIds = Cast::strings((clone $threads)->whereNotNull('runtime_session_id')->pluck('runtime_session_id')->all());
        $files = [];

        $deleted = DB::transaction(function () use ($threads, $ids, $privateIds, $sessionIds, &$files): int {
            $this->closeWork->handle($sessionIds, 'The chat was deleted.');
            $files = $this->removeUploads($privateIds);
            Session::query()->whereIn('id', $sessionIds)->delete();

            return $ids === [] ? 0 : Cast::int($threads->delete());
        });

        foreach ($files as [$disk, $path]) {
            Storage::disk($disk)->delete($path);
        }

        return $deleted;
    }

    /**
     * Remove what members sent into private chats, files kept only for them, getting where the stored bytes are.
     *
     * @param  list<string>  $threadIds
     *
     * @return list<array{string, string}>
     */
    private function removeUploads(array $threadIds): array
    {
        $files = [];

        foreach (Artifact::withTrashed()->where('subject_type', new Thread()->getMorphClass())->whereIn('subject_id', $threadIds)->get() as $artifact) {
            $files[] = [$artifact->disk, $artifact->path];
            $artifact->forceDelete();
        }

        return $files;
    }
}
