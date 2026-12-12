<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_create_label', category: 'gmail')]
class GmailCreateLabelNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Create Label';
    }

    public function description(): string
    {
        return 'Creates a label. Use "Parent/Child" in the name to nest it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Label name', null, 'Clients/Acme'),
                'show_in_message_list' => Field::boolean('Show in the message list', 'Hide it to keep the label out of the way.', true),
                'show_in_label_list' => Field::select('Show in the sidebar', [
                    'labelShow' => 'Always',
                    'labelShowIfUnread' => 'Only with unread mail',
                    'labelHide' => 'Never',
                ], null, 'labelShow'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/users/me/labels', $config, [
            'name' => $config['name'],
            'messageListVisibility' => ($config['show_in_message_list'] ?? true) ? 'show' : 'hide',
            'labelListVisibility' => $config['show_in_label_list'] ?? 'labelShow',
        ]);
    }
}
