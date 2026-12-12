<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_new_channel_post', category: 'telegram')]
class TelegramNewChannelPostNode extends AbstractTelegramTriggerNode
{
    public function name(): string
    {
        return 'Telegram: New Channel Post';
    }

    public function description(): string
    {
        return 'Starts a flow when a post is published in a channel the bot is an admin of. Needs instant delivery.';
    }

    public function kind(): string
    {
        return 'channel_post';
    }

    public function triggerName(): string
    {
        return 'Telegram: New channel post';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a post is published in a channel the bot manages.';
    }
}
