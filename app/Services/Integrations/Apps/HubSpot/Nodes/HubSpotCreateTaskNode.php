<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_create_task', category: 'hubspot')]
class HubSpotCreateTaskNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Create Task';
    }

    public function description(): string
    {
        return 'Creates a to-do, linked to a contact, company, deal or ticket, for someone to do.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['object', 'record_id', 'subject'],
            'properties' => [
                ...$this->credentialFields(),
                'object' => Field::select('For', ['contacts' => 'Contact', 'companies' => 'Company', 'deals' => 'Deal', 'tickets' => 'Ticket'], null, 'contacts'),
                'record_id' => Field::text('Record id', 'The id from a previous step (a number).'),
                'subject' => Field::text('Title', null, 'Call back about the quote'),
                'body' => Field::textarea('Notes'),
                'due' => Field::advanced(Field::datetime('Due', 'Empty is now.')),
                'priority' => Field::advanced(Field::select('Priority', ['NONE' => 'None', 'LOW' => 'Low', 'MEDIUM' => 'Medium', 'HIGH' => 'High'], null, 'NONE')),
                'owner_id' => $this->ownerField('Assign to'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = $this->objectOf($config);
        $id = $this->numericId($config, 'record_id', 'The record');
        $priority = in_array($config['priority'] ?? 'NONE', ['NONE', 'LOW', 'MEDIUM', 'HIGH'], true) ? ($config['priority'] ?? 'NONE') : 'NONE';
        $task = $this->hubspot($context, $config, 'POST', '/crm/v3/objects/tasks', [], [
            'properties' => array_filter([
                'hs_task_subject' => $this->requiredString($config, 'subject', 'The title'),
                'hs_task_body' => filled($config['body'] ?? null) ? Cast::string($config['body']) : null,
                'hs_timestamp' => $this->date($config, 'due') ?? now()->utc()->format('Y-m-d\\TH:i:s.v\\Z'),
                'hs_task_status' => 'NOT_STARTED',
                'hs_task_priority' => $priority === 'NONE' ? null : $priority,
                'hubspot_owner_id' => filled($config['owner_id'] ?? null) ? $this->numericId($config, 'owner_id', 'The owner') : null,
            ], fn (mixed $value): bool => $value !== null),
            'associations' => [['to' => ['id' => $id], 'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => self::OBJECTS[$object]['task']]]]],
        ]);

        return ['id' => isset($task['id']) ? Cast::string($task['id']) : null, 'object' => $object, 'record_id' => $id];
    }
}
