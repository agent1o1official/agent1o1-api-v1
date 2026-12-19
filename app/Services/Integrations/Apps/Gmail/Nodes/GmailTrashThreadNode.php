<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_trash_thread', category: 'gmail')]
class GmailTrashThreadNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Move Conversation to Trash';
    }

    public function description(): string
    {
        return 'Moves a whole conversation to the trash.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['thread_id'],
            'properties' => [
                ...$this->credentialFields(),
                'thread_id' => Field::dynamic('Thread', 'gmail.threads', 'The conversation to trash.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $thread = $this->post($context, '/users/me/threads/'.$this->pathId($config, 'thread_id', 'The conversation').'/trash', $config);

        return ['trashed' => true, 'thread_id' => $thread['id'] ?? $config['thread_id']];
    }
}
