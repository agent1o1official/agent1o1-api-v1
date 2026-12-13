<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Data\Channels\InboundMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\ChannelInbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Route one received message off the webhook's request. */
#[Timeout(55)]
#[Tries(3)]
final class RouteInboundMessageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $messageId,
        public InboundMessage $inbound,
    ) {}

    /** Route it, once. */
    public function handle(ChannelInbox $inbox): void
    {
        $message = ChannelMessage::query()->find($this->messageId);

        if ($message instanceof ChannelMessage && $message->status === ChannelMessageStatus::Received) {
            $inbox->handle($message, $this->inbound);
        }
    }
}
