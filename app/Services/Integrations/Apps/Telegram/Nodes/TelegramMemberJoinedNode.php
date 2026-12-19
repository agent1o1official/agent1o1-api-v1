<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_member_joined', category: 'telegram')]
class TelegramMemberJoinedNode extends AbstractTelegramTriggerNode
{
    public function name(): string
    {
        return 'Telegram: Member Joined';
    }

    public function description(): string
    {
        return 'Starts a flow when someone joins a group the bot is in. Needs instant delivery.';
    }

    public function kind(): string
    {
        return 'member_joined';
    }

    public function triggerName(): string
    {
        return 'Telegram: Member joined';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when someone joins a group or supergroup the bot is in.';
    }
}
