<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_contact_tags', category: 'activecampaign')]
class ActiveCampaignListContactTagsNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Contact Tags';
    }

    public function description(): string
    {
        return 'Lists the tags a contact has.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['contact'],
            'properties' => [
                ...$this->credentialFields(),
                'contact' => $this->contactField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $contact = $this->contactId($context, $config);
        $links = array_values(array_filter((array) (data_get((array) $this->ac($context, $config, 'GET', "/contacts/{$contact}/contactTags"), 'contactTags') ?? []), is_array(...)));
        $tags = [];

        foreach ($links as $link) {
            $tag = (array) (data_get((array) $this->ac($context, $config, 'GET', '/tags/'.Cast::int($link['tag'])), 'tag') ?? []);
            $tags[] = ['id' => Cast::int($link['tag']), 'name' => $tag['tag'] ?? null];
        }

        return ['tags' => $tags, 'count' => count($tags)];
    }
}
