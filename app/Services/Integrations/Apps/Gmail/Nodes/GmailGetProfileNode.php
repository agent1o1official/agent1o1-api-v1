<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_get_profile', category: 'gmail')]
class GmailGetProfileNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Get Profile';
    }

    public function description(): string
    {
        return 'Reads the connected mailbox: its address and how many messages and conversations it holds.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $profile = $this->get($context, '/users/me/profile', $config);

        return ['email' => $profile['emailAddress'] ?? null, 'messages_total' => $profile['messagesTotal'] ?? null, 'threads_total' => $profile['threadsTotal'] ?? null, 'history_id' => $profile['historyId'] ?? null];
    }
}
