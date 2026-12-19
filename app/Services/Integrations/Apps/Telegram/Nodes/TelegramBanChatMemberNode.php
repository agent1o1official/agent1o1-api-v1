<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_ban_chat_member', category: 'telegram')]
class TelegramBanChatMemberNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Ban Member';
    }

    public function description(): string
    {
        return 'Removes someone from a group or channel and stops them coming back, optionally for a while and deleting their messages.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'user_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'user_id' => Field::integer('Person id', 'Their numeric Telegram id.'),
                'ban_hours' => Field::integer('Ban for (hours)', 'Leave empty for good. Under 30 seconds or over 366 days counts as for good.', null, 1, 8784),
                'revoke_messages' => Field::boolean('Delete their messages', 'Remove everything they sent in the chat.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $user = $this->requiredInt($config, 'user_id', 'The person id');

        $this->call($context, $config, 'banChatMember', [
            'chat_id' => $chat,
            'user_id' => $user,
            'until_date' => is_numeric($config['ban_hours'] ?? null) ? now()->addHours(Cast::int($config['ban_hours']))->getTimestamp() : null,
            'revoke_messages' => filter_var($config['revoke_messages'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
        ]);

        return ['banned' => true, 'chat_id' => $chat, 'user_id' => $user];
    }
}
