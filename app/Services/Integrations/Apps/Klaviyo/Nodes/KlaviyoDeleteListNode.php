<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_delete_list', category: 'klaviyo')]
class KlaviyoDeleteListNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Delete List';
    }

    public function description(): string
    {
        return 'Deletes a list (its profiles stay in Klaviyo).';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->resourceId($config, 'list_id', 'The list');

        $this->klaviyo($context, $config, 'DELETE', "/lists/{$id}/");

        return ['deleted' => true, 'list_id' => $id];
    }
}
