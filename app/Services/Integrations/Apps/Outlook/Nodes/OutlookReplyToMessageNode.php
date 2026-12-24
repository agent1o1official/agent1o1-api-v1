<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_reply_to_message', category: 'outlook')]
class OutlookReplyToMessageNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Reply to Message';
    }

    public function description(): string
    {
        return 'Replies to a message in its thread (reply-all when asked).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
                'body' => Field::textarea('Reply'),
                'reply_all' => Field::boolean('Reply all'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $action = ($config['reply_all'] ?? false) ? 'replyAll' : 'reply';

        return $this->post($context, '/me/messages/'.rawurlencode(Cast::string($config['message_id']))."/{$action}", $config, [
            'comment' => $config['body'],
        ]);
    }
}
