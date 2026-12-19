<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'postmark_get_delivery_stats', category: 'postmark')]
class PostmarkGetDeliveryStatsNode extends AbstractPostmarkNode
{
    public function name(): string
    {
        return 'Postmark: Get Bounce Counts';
    }

    public function description(): string
    {
        return 'Reads how many addresses are deactivated and the bounces by type.';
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
        $stats = (array) $this->postmark($context, $config, 'GET', '/deliverystats');

        return ['inactive' => $stats['InactiveMails'] ?? 0, 'bounces' => array_values(array_map(fn (array $bounce): array => ['type' => $bounce['Type'] ?? $bounce['Name'] ?? null, 'name' => $bounce['Name'] ?? null, 'count' => $bounce['Count'] ?? 0], array_filter((array) ($stats['Bounces'] ?? []), is_array(...))))];
    }
}
