<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_subscribe_to_list', category: 'activecampaign')]
class ActiveCampaignSubscribeToListNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Subscribe Contact to List';
    }

    public function description(): string
    {
        return 'Puts a contact on a list as subscribed.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'contact'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->listField(),
                'contact' => $this->contactField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = $this->numericId($config, 'list_id', 'The list');
        $contact = $this->contactId($context, $config);

        $this->ac($context, $config, 'POST', '/contactLists', ['contactList' => ['list' => $list, 'contact' => $contact, 'status' => 1]]);

        return ['subscribed' => true, 'list_id' => $list, 'contact_id' => $contact];
    }
}
