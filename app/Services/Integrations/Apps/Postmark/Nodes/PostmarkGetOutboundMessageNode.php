<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_get_outbound_message', category: 'postmark')]
class PostmarkGetOutboundMessageNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Get Sent Message';
    }

    public function description(): string
    {
        return 'Reads one sent email with its recipients, status and every event (delivered, opened, clicked...).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::text('Message id', 'The id Send Email returned.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $message = (array) $this->postmark($context, $config, 'GET', '/messages/outbound/'.$this->pathPart($config, 'message_id', 'The message id').'/details');

        return [
            ...$this->shapeMessage(Cast::array($message)),
            'events' => array_values(array_map(fn (array $event): array => ['type' => $event['Type'] ?? null, 'at' => $event['ReceivedAt'] ?? null, 'recipient' => $event['Recipient'] ?? null, 'details' => $event['Details'] ?? null], array_filter((array) ($message['MessageEvents'] ?? []), is_array(...)))),
        ];
    }
}
