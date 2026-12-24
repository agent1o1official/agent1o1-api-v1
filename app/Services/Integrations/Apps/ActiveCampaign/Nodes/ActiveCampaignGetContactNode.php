<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_get_contact', category: 'activecampaign')]
class ActiveCampaignGetContactNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Get Contact';
    }

    public function description(): string
    {
        return 'Gets a contact by email or id, with their custom fields.';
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
        $id = $this->contactId($context, $config);
        $result = (array) $this->ac($context, $config, 'GET', "/contacts/{$id}");

        return $this->shapeContact(Cast::array($result['contact'] ?? []), (array) ($result['fieldValues'] ?? []));
    }
}
