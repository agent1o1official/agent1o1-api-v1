<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_new_poll_answer', category: 'telegram')]
class TelegramNewPollAnswerNode extends AbstractTelegramTriggerNode
{
    public function name(): string
    {
        return 'Telegram: Poll Answered';
    }

    public function description(): string
    {
        return 'Starts a flow when someone votes in a non-anonymous poll the bot sent. Needs instant delivery.';
    }

    public function kind(): string
    {
        return 'poll_answer';
    }

    public function triggerName(): string
    {
        return 'Telegram: Poll answered';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when someone votes in a poll the bot sent.';
    }

    protected function filterFields(): array
    {
        return [
            'poll_id' => Field::text('Only this poll', 'The poll\'s id, from the Send Poll step. Leave empty for every poll.'),
        ];
    }

    protected function wants(array $item, array $config): bool
    {
        $poll = trim(Cast::string($config['poll_id'] ?? ''));

        return ($item['kind'] ?? null) === $this->kind() && ($poll === '' || Cast::string($item['poll_id'] ?? '') === $poll);
    }
}
