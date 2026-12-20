<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_projects_create_milestone', category: 'zoho_projects')]
class ZohoProjectsCreateMilestoneNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: Create Milestone';
    }

    public function description(): string
    {
        return 'Adds a milestone to a project.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project_id', 'name', 'end_date'],
            'properties' => [
                ...$this->credentialFields(),
                'project_id' => $this->projectField(),
                'name' => Field::text('Name', null, 'Beta release'),
                'start_date' => Field::datetime('Start', 'Empty is the end date.'),
                'end_date' => Field::datetime('End'),
                'owner_id' => Field::advanced($this->userField('Owner')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $project = $this->numericId($config, 'project_id', 'The project');
        $end = $this->date($config, 'end_date') ?? throw new InvalidArgumentException('The end date is required.');

        $milestone = $this->projects($context, $config, 'POST', "/projects/{$project}/milestones", [], array_filter([
            'name' => $this->requiredString($config, 'name', 'The name'),
            'start_date' => $this->date($config, 'start_date') ?? $end,
            'end_date' => $end,
            'owner' => $this->optionalId($config, 'owner_id', 'The owner'),
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapeMilestone(Cast::array(data_get($milestone, 'milestones.0') ?? $milestone));
    }
}
