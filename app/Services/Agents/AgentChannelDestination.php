<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Actions\Agents\ReceiveCustomerMessage;
use App\Contracts\Channels\ChannelDestination;
use App\Data\Channels\InboundMessage;
use App\Models\Agents\AgentDeployment;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;

/** Deployed agents as where a channel account's messages go: the account names its deployment. */
final readonly class AgentChannelDestination implements ChannelDestination
{
    public const string KEY = 'agent';

    public function __construct(private ReceiveCustomerMessage $receive, private PlaceCommands $commands, private ChatApprovals $approvals) {}

    /** Get the key accounts name it by. */
    public function key(): string
    {
        return self::KEY;
    }

    /** Hand a customer's message to the account's deployed agent. */
    public function receive(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): void
    {
        if ($this->approvals->handle($conversation, $message, $inbound)) {
            return;
        }

        $deployment = AgentDeployment::query()->with('agent')->find($conversation->destination_id ?? $conversation->account->destination_id);

        if ($deployment instanceof AgentDeployment && ! $this->commands->handle($deployment, $conversation, $message, $inbound)) {
            $this->receive->handle($deployment, $conversation, $message, $inbound);
        }
    }
}
