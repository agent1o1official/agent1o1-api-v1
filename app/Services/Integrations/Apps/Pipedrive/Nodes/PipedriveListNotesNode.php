<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_list_notes', category: 'pipedrive')]
class PipedriveListNotesNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: List Notes';
    }

    public function description(): string
    {
        return 'Lists the notes on a deal, person, organization or lead, newest first.';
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
                'deal_id' => Field::text('Deal id', 'A number. Give one of deal, person or organization.'),
                'person_id' => Field::advanced(Field::text('Person id', 'A number.')),
                'org_id' => Field::advanced(Field::text('Organization id', 'A number.')),
                'limit' => Field::integer('Max results', null, 50, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $notes = $this->listAll($context, $config, '/notes', ['deal_id' => $this->optionalId($config, 'deal_id', 'The deal'), 'person_id' => $this->optionalId($config, 'person_id', 'The person'), 'org_id' => $this->optionalId($config, 'org_id', 'The organization'), 'sort' => 'add_time DESC'], $this->limit($config, 50, 500));

        return ['notes' => array_map(fn (array $note): array => ['id' => $note['id'] ?? null, 'content' => $note['content'] ?? null, 'created_at' => $note['add_time'] ?? null, 'author' => data_get($note, 'user.name')], $notes), 'count' => count($notes)];
    }
}
