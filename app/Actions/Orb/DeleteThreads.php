<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Actions\Approvals\CloseApprovals;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Orb\ThreadKind;
use App\Enums\Runs\RunStatus;
use App\Events\Runs\RunCancelled;
use App\Models\Approvals\Approval;
use App\Models\Artifacts\Artifact;
use App\Models\Orb\Thread;
use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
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
    public function __construct(private CloseApprovals $approvals) {}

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
            $calls = ToolCall::query()->whereIn('session_id', $sessionIds)->whereNotNull('approval_id')->select('approval_id');
            $this->approvals->handle(Approval::query()->whereIn('id', $calls), ApprovalStatus::Withdrawn, 'The chat was deleted.');
            $this->cancelRuns($sessionIds);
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
     * Cancel the runs that were working in the sessions, so a schedule isn't held back by a run nobody can finish.
     *
     * @param  list<string>  $sessionIds
     */
    private function cancelRuns(array $sessionIds): void
    {
        $runs = Run::query()->whereIn('id', Turn::query()->whereIn('session_id', $sessionIds)->whereNotNull('run_id')->select('run_id'))->whereIn('status', RunStatus::inFlight())->get();

        foreach ($runs as $run) {
            $run->update(['status' => RunStatus::Cancelled, 'finished_at' => now()]);
            event(new RunCancelled($run));
        }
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
