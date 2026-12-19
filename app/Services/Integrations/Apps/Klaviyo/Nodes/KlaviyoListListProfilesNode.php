<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_list_list_profiles', category: 'klaviyo')]
class KlaviyoListListProfilesNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: List Profiles on a List';
    }

    public function description(): string
    {
        return 'Lists the profiles on a list or in a segment.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->listField(),
                'limit' => Field::integer('Max results', null, 50, 1, 10000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->resourceId($config, 'list_id', 'The list');
        [$profiles] = $this->listAll($context, $config, "/lists/{$id}/profiles/", [], $this->limit($config, 50, 10000), 100);

        return ['profiles' => array_map($this->shapeProfile(...), $profiles), 'count' => count($profiles), 'list_id' => $id];
    }
}
