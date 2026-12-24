<?php

declare(strict_types=1);

namespace App\Jobs\Orb;

use App\Enums\Orb\ReplyWatchStatus;
use App\Models\Orb\ReplyWatch;
use App\Services\Orb\Inbox\ReplyWatches;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/** See whether a watched email thread got its reply. */
#[Tries(1)]
#[UniqueFor(900)]
final class CheckReplyWatchJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public string $watchId) {}

    /** Get the key two checks of one thread share. */
    public function uniqueId(): string
    {
        return $this->watchId;
    }

    /** Check it. */
    public function handle(ReplyWatches $watches): void
    {
        $watch = ReplyWatch::query()->with(['workspace', 'user'])->where('status', ReplyWatchStatus::Waiting)->find($this->watchId);

        if ($watch instanceof ReplyWatch) {
            $watches->check($watch);
        }
    }
}
