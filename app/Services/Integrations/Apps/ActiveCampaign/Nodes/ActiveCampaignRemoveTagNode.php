<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_remove_tag', category: 'activecampaign')]
class ActiveCampaignRemoveTagNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Remove Tag from Contact';
    }

    public function description(): string
    {
        return 'Takes a tag off a contact.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['tag_id', 'contact'],
            'properties' => [
                ...$this->credentialFields(),
                'tag_id' => Field::dynamic('Tag', 'activecampaign.tags', 'Pick a tag.', 'customer', type: 'integer'),
                'contact' => $this->contactField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tag = $this->numericId($config, 'tag_id', 'The tag');
        $contact = $this->contactId($context, $config);
        $links = array_values(array_filter((array) (data_get((array) $this->ac($context, $config, 'GET', "/contacts/{$contact}/contactTags"), 'contactTags') ?? []), is_array(...)));
        $link = collect($links)->first(fn (array $item): bool => Cast::int($item['tag'] ?? 0) === $tag);

        if ($link === null) {
            return ['untagged' => false, 'tag_id' => $tag, 'contact_id' => $contact, 'reason' => 'The contact does not have this tag.'];
        }

        $this->ac($context, $config, 'DELETE', '/contactTags/'.Cast::int($link['id']));

        return ['untagged' => true, 'tag_id' => $tag, 'contact_id' => $contact];
    }
}
