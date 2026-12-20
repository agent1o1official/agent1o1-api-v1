<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_add_note', category: 'activecampaign')]
class ActiveCampaignAddNoteNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Add Note';
    }

    public function description(): string
    {
        return 'Adds a note to a contact or a deal.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['note'],
            'properties' => [
                ...$this->credentialFields(),
                'note' => Field::textarea('Note'),
                'on' => Field::select('Add it to', ['contact' => 'A contact', 'deal' => 'A deal'], null, 'contact'),
                'contact' => Field::advanced($this->contactField()),
                'deal_id' => Field::advanced(Field::text('Deal id')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $onDeal = ($config['on'] ?? 'contact') === 'deal';
        $note = (array) (data_get((array) $this->ac($context, $config, 'POST', '/notes', ['note' => [
            'note' => $this->requiredString($config, 'note', 'The note'),
            'relid' => $onDeal ? $this->numericId($config, 'deal_id', 'The deal id') : $this->contactId($context, $config),
            'reltype' => $onDeal ? 'Deal' : 'Subscriber',
        ]]), 'note') ?? []);

        return ['id' => isset($note['id']) ? Cast::int($note['id']) : null, 'note' => $note['note'] ?? null, 'created_at' => $this->iso($note['cdate'] ?? null)];
    }
}
