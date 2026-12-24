<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_delete_list', category: 'sendgrid')]
class SendGridDeleteListNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Delete List';
    }

    public function description(): string
    {
        return 'Deletes a marketing list, and optionally the contacts on it. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->listField(),
                'delete_contacts' => Field::advanced(Field::boolean('Delete the contacts too', 'Otherwise they stay in SendGrid, just off the list.', false)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->identifier($config, 'list_id', 'The list');

        $this->sendgrid($context, $config, 'DELETE', '/marketing/lists/'.rawurlencode($id), query: ['delete_contacts' => ($config['delete_contacts'] ?? false) ? 'true' : 'false']);

        return ['deleted' => true, 'list_id' => $id];
    }
}
