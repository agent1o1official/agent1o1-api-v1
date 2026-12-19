<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_list_segment_profiles', category: 'klaviyo')]
class KlaviyoListSegmentProfilesNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: List Segment Profiles';
    }

    public function description(): string
    {
        return 'Lists the profiles currently in a segment.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['segment_id'],
            'properties' => [
                ...$this->credentialFields(),
                'segment_id' => Field::dynamic('Segment', 'klaviyo.segments', 'Pick a segment.', 'Big spenders'),
                'limit' => Field::integer('Max results', null, 50, 1, 10000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->resourceId($config, 'segment_id', 'The segment');
        [$profiles] = $this->listAll($context, $config, "/segments/{$id}/profiles/", [], $this->limit($config, 50, 10000), 100);

        return ['profiles' => array_map($this->shapeProfile(...), $profiles), 'count' => count($profiles), 'segment_id' => $id];
    }
}
