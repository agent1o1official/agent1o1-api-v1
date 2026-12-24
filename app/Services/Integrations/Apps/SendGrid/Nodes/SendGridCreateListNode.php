<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_create_list', category: 'sendgrid')]
class SendGridCreateListNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Create List';
    }

    public function description(): string
    {
        return 'Creates a marketing list.';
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
                'name' => Field::text('Name', null, 'Newsletter'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = (array) $this->sendgrid($context, $config, 'POST', '/marketing/lists', ['name' => $this->requiredString($config, 'name', 'The name')]);

        return ['id' => $list['id'] ?? null, 'name' => $list['name'] ?? null, 'contacts' => $list['contact_count'] ?? 0];
    }
}
