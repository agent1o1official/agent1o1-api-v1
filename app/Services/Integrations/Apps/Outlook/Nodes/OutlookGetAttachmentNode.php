<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_get_attachment', category: 'outlook')]
class OutlookGetAttachmentNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Get Attachment';
    }

    public function description(): string
    {
        return 'Downloads a file attached to a message as base64. Attached emails and cloud links have no file content.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id', 'attachment_id'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
                'attachment_id' => Field::text('Attachment id', 'From List Attachments.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $file = $this->get($context, '/me/messages/'.$this->pathId($config, 'message_id', 'The message').'/attachments/'.$this->pathId($config, 'attachment_id', 'The attachment'), $config);

        return ['id' => $file['id'] ?? null, 'name' => $file['name'] ?? null, 'content_type' => $file['contentType'] ?? null, 'size' => $file['size'] ?? null, 'content_base64' => $file['contentBytes'] ?? null];
    }
}
