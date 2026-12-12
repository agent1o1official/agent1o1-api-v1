<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_archive_message', category: 'gmail')]
class GmailArchiveMessageNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Archive Message';
    }

    public function description(): string
    {
        return 'Takes a message out of the inbox. It stays in All Mail.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'gmail.messages', 'Pick a recent email, or map a message ID from an earlier step.', '18c2f0a1b2c3d4e5'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $message = $this->post($context, '/users/me/messages/'.$this->pathId($config, 'message_id', 'The message').'/modify', $config, ['removeLabelIds' => ['INBOX']]);

        return ['archived' => true, 'message_id' => $message['id'] ?? $config['message_id'], 'label_ids' => $message['labelIds'] ?? []];
    }
}
