<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_edited_message', category: 'telegram')]
class TelegramEditedMessageNode extends AbstractTelegramTriggerNode
{
    public function name(): string
    {
        return 'Telegram: Message Edited';
    }

    public function description(): string
    {
        return 'Starts a flow when someone edits a message the bot can see. Needs instant delivery.';
    }

    public function kind(): string
    {
        return 'edited_message';
    }

    public function triggerName(): string
    {
        return 'Telegram: Message edited';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a message in a chat the bot is in is edited.';
    }
}
