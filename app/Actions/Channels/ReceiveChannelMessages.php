<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Data\Channels\ChannelFile;
use App\Data\Channels\InboundMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Jobs\Channels\RouteInboundMessageJob;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelMessage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Log the messages a webhook carried, once per provider event, and route each on the queue. */
final readonly class ReceiveChannelMessages
{
    /**
     * Receive them, counting the new ones.
     *
     * @param  list<InboundMessage>  $messages
     */
    public function handle(ChannelAccount $account, array $messages): int
    {
        if (! $account->isActive()) {
            return 0;
        }

        $received = 0;

        foreach ($messages as $inbound) {
            $logged = ChannelMessage::query()->firstOrCreate(
                ['idempotency_key' => "in:{$account->id}:{$inbound->eventId}"],
                [
                    'account_id' => $account->id,
                    'direction' => MessageDirection::Inbound,
                    'status' => ChannelMessageStatus::Received,
                    'external_message_id' => $inbound->externalMessageId,
                    'text' => $inbound->text,
                    'payload' => array_filter(['button_id' => $inbound->buttonId, 'from' => $inbound->externalUserId]),
                ],
            );

            if ($logged->wasRecentlyCreated) {
                $received++;

                try {
                    dispatch(new RouteInboundMessageJob($logged->id, $inbound->withFiles(array_map($this->keep(...), $inbound->files))));
                } catch (Throwable $exception) {
                    // Let the service's retry bring it back, rather than treat it as already received.
                    $logged->delete();

                    throw $exception;
                }
            }
        }

        return $received;
    }

    /** Put the bytes that came with a message in storage until it is read. */
    private function keep(ChannelFile $file): ChannelFile
    {
        if ($file->content === null) {
            return $file;
        }

        $path = 'channel-inbox/'.Str::uuid7();
        Storage::disk(config()->string('artifacts.disk'))->put($path, $file->content);

        return $file->storedAt($path);
    }
}
