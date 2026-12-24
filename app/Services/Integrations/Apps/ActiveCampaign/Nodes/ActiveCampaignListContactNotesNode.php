<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_contact_notes', category: 'activecampaign')]
class ActiveCampaignListContactNotesNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Contact Notes';
    }

    public function description(): string
    {
        return 'Lists the notes on a contact.';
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
        $notes = array_values(array_filter((array) (data_get((array) $this->ac($context, $config, 'GET', "/contacts/{$contact}/notes"), 'notes') ?? []), is_array(...)));

        return ['notes' => array_map(fn (array $note): array => ['id' => Cast::int($note['id']), 'note' => $note['note'] ?? null, 'created_at' => $this->iso($note['cdate'] ?? null)], $notes), 'count' => count($notes)];
    }
}
