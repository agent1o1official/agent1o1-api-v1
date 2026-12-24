<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'outlook_reply_all', category: 'outlook')]
class OutlookReplyAllNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Reply to All';
    }

    public function description(): string
    {
        return 'Replies to everyone on a message, keeping the thread.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id', 'comment'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
                'comment' => Field::textarea('Reply'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $comment = trim(Cast::string($config['comment'] ?? ''));

        if ($comment === '') {
            throw new InvalidArgumentException('The reply is required.');
        }

        $this->post($context, '/me/messages/'.$this->pathId($config, 'message_id', 'The message').'/replyAll', $config, ['comment' => $comment]);

        return ['replied' => true, 'message_id' => trim(Cast::string($config['message_id']))];
    }
}
