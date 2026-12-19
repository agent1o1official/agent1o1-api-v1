<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Data\Channels\ChannelFile;
use App\Data\Channels\InboundMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\ChannelInbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Storage;

/** Route one received message off the webhook's request; one with files gets longer, on the long-running queue, as they are fetched first. */
#[Tries(3)]
final class RouteInboundMessageJob implements ShouldQueue
{
    use Queueable;

    /** The seconds it may run. */
    public int $timeout;

    public function __construct(
        public string $messageId,
        public InboundMessage $inbound,
    ) {
        $this->timeout = $inbound->files === [] ? 55 : 300;

        if ($inbound->files !== []) {
            $this->onConnection(config()->string('queue.long_running_connection'));
        }
    }

    /** Route it, once, then drop the files it brought. */
    public function handle(ChannelInbox $inbox): void
    {
        $message = ChannelMessage::query()->find($this->messageId);

        if ($message instanceof ChannelMessage && $message->status === ChannelMessageStatus::Received) {
            $inbox->handle($message, $this->inbound);
        }

        Storage::disk(config()->string('artifacts.disk'))->delete(array_values(array_filter(array_map(fn (ChannelFile $file): ?string => $file->stored, $this->inbound->files))));
    }
}
