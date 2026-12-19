<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Models\Channels\ChannelConversation;
use App\Services\Channels\LiveReplies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Show how far a reply being written has come; a missed one is made up for by the next. */
#[Timeout(30)]
#[Tries(1)]
final class ShowLiveReplyJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $conversationId, public string $key)
    {
        $lane = config('queue.lanes.channels');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /** Show it. */
    public function handle(LiveReplies $replies): void
    {
        $conversation = ChannelConversation::query()->with('account')->find($this->conversationId);

        if ($conversation instanceof ChannelConversation) {
            $replies->show($conversation, $this->key);
        }
    }
}
