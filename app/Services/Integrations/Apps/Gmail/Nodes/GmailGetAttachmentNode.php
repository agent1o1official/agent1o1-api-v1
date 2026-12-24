<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_get_attachment', category: 'gmail')]
class GmailGetAttachmentNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Get Attachment';
    }

    public function description(): string
    {
        return 'Downloads one attachment of an email as base64. Get Message lists the attachment IDs.';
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
                'message_id' => Field::dynamic('Message', 'gmail.messages', 'Pick a recent email, or map a message ID from an earlier step.', '18c2f0a1b2c3d4e5'),
                'attachment_id' => Field::text('Attachment ID', 'The "attachmentId" of a part in Get Message\'s payload.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $attachment = $this->get(
            $context,
            '/users/me/messages/'.rawurlencode(Cast::string($config['message_id'])).'/attachments/'.rawurlencode(Cast::string($config['attachment_id'])),
            $config,
        );

        return [
            'size' => Cast::int($attachment['size'] ?? 0),
            // Gmail sends base64url; hand on ordinary base64, which every consumer reads.
            'content_base64' => strtr(Cast::string($attachment['data'] ?? ''), '-_', '+/'),
        ];
    }
}
