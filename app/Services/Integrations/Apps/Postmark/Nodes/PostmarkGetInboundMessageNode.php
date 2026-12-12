<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_get_inbound_message', category: 'postmark')]
class PostmarkGetInboundMessageNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Get Received Email';
    }

    public function description(): string
    {
        return 'Reads one received email: sender, recipients, text, HTML, the reply without the quoted history, and attachment details.';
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
                'message_id' => Field::text('Message id'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->inbound(Cast::array($this->postmark($context, $config, 'GET', '/messages/inbound/'.$this->pathPart($config, 'message_id', 'The message id').'/details')));
    }
}
