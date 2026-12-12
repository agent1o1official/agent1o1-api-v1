<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_add_note', category: 'hubspot')]
class HubSpotAddNoteNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Add Note';
    }

    public function description(): string
    {
        return 'Logs a note on a contact, company, deal or ticket.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['object', 'record_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'object' => Field::select('On', ['contacts' => 'Contact', 'companies' => 'Company', 'deals' => 'Deal', 'tickets' => 'Ticket'], null, 'contacts'),
                'record_id' => Field::text('Record id', 'The id from a previous step (a number).'),
                'text' => Field::textarea('Note', 'Plain text or simple HTML.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = $this->objectOf($config);
        $id = $this->numericId($config, 'record_id', 'The record');
        $note = $this->hubspot($context, $config, 'POST', '/crm/v3/objects/notes', [], [
            'properties' => ['hs_note_body' => $this->requiredString($config, 'text', 'The note'), 'hs_timestamp' => now()->utc()->format('Y-m-d\\TH:i:s.v\\Z')],
            'associations' => [['to' => ['id' => $id], 'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => self::OBJECTS[$object]['note']]]]],
        ]);

        return ['id' => isset($note['id']) ? Cast::string($note['id']) : null, 'object' => $object, 'record_id' => $id];
    }
}
