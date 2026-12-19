<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_add_tag', category: 'activecampaign')]
class ActiveCampaignAddTagNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Add Tag to Contact';
    }

    public function description(): string
    {
        return 'Puts a tag on a contact, which can start automations that wait for it.';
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

        $this->ac($context, $config, 'POST', '/contactTags', ['contactTag' => ['contact' => $contact, 'tag' => $tag]]);

        return ['tagged' => true, 'tag_id' => $tag, 'contact_id' => $contact];
    }
}
