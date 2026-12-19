<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'outlook_forward_message', category: 'outlook')]
class OutlookForwardMessageNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Forward Message';
    }

    public function description(): string
    {
        return 'Forwards a message, with its attachments, to other people with a note of your own.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id', 'to'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
                'to' => Field::emails('Forward to'),
                'comment' => Field::textarea('Your note', 'Written above the forwarded message.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $to = $this->recipients($config['to'] ?? '');

        if ($to === []) {
            throw new InvalidArgumentException('At least one recipient is required.');
        }

        $this->post($context, '/me/messages/'.$this->pathId($config, 'message_id', 'The message').'/forward', $config, ['comment' => Cast::string($config['comment'] ?? ''), 'toRecipients' => $to]);

        return ['forwarded' => true, 'message_id' => trim(Cast::string($config['message_id'])), 'to' => array_column(array_column($to, 'emailAddress'), 'address')];
    }
}
