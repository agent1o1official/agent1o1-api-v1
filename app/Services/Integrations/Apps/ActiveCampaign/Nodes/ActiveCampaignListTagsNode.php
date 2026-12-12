<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_tags', category: 'activecampaign')]
class ActiveCampaignListTagsNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Tags';
    }

    public function description(): string
    {
        return 'Lists the account\'s tags, optionally matching a search.';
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
                'search' => Field::text('Name contains'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tags = $this->listAll($context, $config, '/tags', 'tags', ['search' => filled($config['search'] ?? null) ? Cast::string($config['search']) : null], 1000);

        return ['tags' => array_map(fn (array $tag): array => ['id' => Cast::int($tag['id']), 'name' => $tag['tag'] ?? null, 'type' => $tag['tagType'] ?? null, 'contact_count' => isset($tag['subscriber_count']) ? Cast::int($tag['subscriber_count']) : null], $tags), 'count' => count($tags)];
    }
}
