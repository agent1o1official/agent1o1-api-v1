<?php

declare(strict_types=1);

namespace App\Jobs\Orb;

use App\Models\Orb\Inbox;
use App\Services\Orb\Inbox\InboxSorter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\UniqueFor;

/** Sort one member's new mail; only one check of a mailbox runs at a time. */
#[UniqueFor(900)]
final class SortInboxJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public string $inboxId)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Get the mailbox the lock is for. */
    public function uniqueId(): string
    {
        return $this->inboxId;
    }

    /** Sort it. */
    public function handle(InboxSorter $sorter): void
    {
        $inbox = Inbox::query()->with(['workspace', 'user'])->find($this->inboxId);

        if ($inbox instanceof Inbox) {
            $sorter->check($inbox);
        }
    }
}
