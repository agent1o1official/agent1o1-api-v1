<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_list_segments', category: 'klaviyo')]
class KlaviyoListSegmentsNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: List Segments';
    }

    public function description(): string
    {
        return 'Lists the account\'s segments.';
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
        [$segments] = $this->listAll($context, $config, '/segments', [], 1000, 10);

        return ['segments' => array_map(fn (array $segment): array => ['id' => $segment['id'] ?? null, 'name' => data_get($segment, 'attributes.name'), 'active' => data_get($segment, 'attributes.is_active'), 'created_at' => data_get($segment, 'attributes.created')], $segments), 'count' => count($segments)];
    }
}
