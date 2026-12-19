<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_list_lists', category: 'klaviyo')]
class KlaviyoListListsNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: List Lists';
    }

    public function description(): string
    {
        return 'Lists the account\'s lists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        [$lists] = $this->listAll($context, $config, '/lists', [], 1000, 10);

        return ['lists' => array_map($this->shapeList(...), $lists), 'count' => count($lists)];
    }
}
