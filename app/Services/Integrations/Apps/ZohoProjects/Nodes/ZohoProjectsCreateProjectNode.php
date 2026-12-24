<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_create_project', category: 'zoho_projects')]
class ZohoProjectsCreateProjectNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: Create Project';
    }

    public function description(): string
    {
        return 'Creates a project.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Website relaunch'),
                'description' => Field::textarea('Description'),
                'owner_id' => Field::advanced($this->userField('Owner')),
                'start_date' => Field::advanced(Field::datetime('Start')),
                'end_date' => Field::advanced(Field::datetime('End')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $project = $this->projects($context, $config, 'POST', '/projects', [], array_filter([
            'name' => $this->requiredString($config, 'name', 'The name'),
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'owner' => $this->optionalId($config, 'owner_id', 'The owner'),
            'start_date' => $this->date($config, 'start_date'),
            'end_date' => $this->date($config, 'end_date'),
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapeProject(Cast::array(data_get($project, 'projects.0') ?? $project));
    }
}
