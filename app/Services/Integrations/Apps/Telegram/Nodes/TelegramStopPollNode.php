<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_stop_poll', category: 'telegram')]
class TelegramStopPollNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Stop Poll';
    }

    public function description(): string
    {
        return 'Closes a poll the bot sent and returns the final votes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'message_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'message_id' => Field::integer('Poll message id', 'The id of the message the poll was sent in.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $poll = (array) $this->call($context, $config, 'stopPoll', ['chat_id' => $chat, 'message_id' => $this->requiredInt($config, 'message_id', 'The poll message id')]);

        return [
            'poll_id' => $poll['id'] ?? null,
            'question' => $poll['question'] ?? null,
            'total_voters' => $poll['total_voter_count'] ?? null,
            'is_closed' => $poll['is_closed'] ?? true,
            'options' => array_map(fn (array $option): array => ['text' => $option['text'] ?? null, 'votes' => $option['voter_count'] ?? 0], array_filter((array) ($poll['options'] ?? []), is_array(...))),
        ];
    }
}
