<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'airtable_list_bases', category: 'airtable')]
class AirtableListBasesNode extends AbstractAirtableNode
{
    public function name(): string
    {
        return 'Airtable: List Bases';
    }

    public function description(): string
    {
        return 'Lists the bases the token can see.';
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
        $bases = [];
        $offset = null;

        do {
            $page = $this->airtable($context, $config, 'GET', '/meta/bases', ['offset' => $offset]);
            array_push($bases, ...array_values(array_filter((array) ($page['bases'] ?? []), is_array(...))));
            $offset = $page['offset'] ?? null;
        } while ($offset !== null && count($bases) < 1000);

        return ['bases' => array_map(fn (array $base): array => ['id' => $base['id'] ?? null, 'name' => $base['name'] ?? null, 'permission' => $base['permissionLevel'] ?? null], $bases), 'count' => count($bases)];
    }
}
