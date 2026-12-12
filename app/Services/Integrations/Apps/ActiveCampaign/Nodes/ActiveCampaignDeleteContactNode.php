<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_delete_contact', category: 'activecampaign')]
class ActiveCampaignDeleteContactNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Delete Contact';
    }

    public function description(): string
    {
        return 'Deletes a contact and their history. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
        $id = $this->contactId($context, $config);

        $this->ac($context, $config, 'DELETE', "/contacts/{$id}");

        return ['deleted' => true, 'contact_id' => $id];
    }
}
