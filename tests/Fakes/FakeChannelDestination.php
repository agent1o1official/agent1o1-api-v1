<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Channels\ChannelDestination;
use App\Data\Channels\InboundMessage;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;

/** A destination standing in for Orb or an agent, keeping what it was given. */
final class FakeChannelDestination implements ChannelDestination
{
    /** @var list<array{conversation: string, text: string}> */
    public array $received = [];

    public function __construct(private readonly string $key = 'fake_destination') {}

    public function key(): string
    {
        return $this->key;
    }

    public function receive(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): void
    {
        $this->received[] = ['conversation' => $conversation->id, 'text' => $inbound->text];
    }
}
