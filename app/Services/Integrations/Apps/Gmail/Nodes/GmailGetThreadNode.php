<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_get_thread', category: 'gmail')]
class GmailGetThreadNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Get Thread';
    }

    public function description(): string
    {
        return 'Reads a whole conversation: every message in it, oldest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['thread_id'],
            'properties' => [
                ...$this->credentialFields(),
                'thread_id' => Field::dynamic('Thread', 'gmail.threads', 'Pick a conversation, or map a thread ID from an earlier step.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, '/users/me/threads/'.rawurlencode(Cast::string($config['thread_id'])), $config);
    }
}
