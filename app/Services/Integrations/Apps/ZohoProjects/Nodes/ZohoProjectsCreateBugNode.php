<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_create_bug', category: 'zoho_projects')]
class ZohoProjectsCreateBugNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: Create Bug';
    }

    public function description(): string
    {
        return 'Reports a bug (issue) in a project.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project_id', 'title'],
            'properties' => [
                ...$this->credentialFields(),
                'project_id' => $this->projectField(),
                'title' => Field::text('Title', null, 'Checkout fails on Safari'),
                'description' => Field::textarea('Description'),
                'assignee_id' => Field::advanced($this->userField()),
                'due_date' => Field::advanced(Field::datetime('Due')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $project = $this->numericId($config, 'project_id', 'The project');

        $bug = $this->projects($context, $config, 'POST', "/projects/{$project}/issues", [], array_filter([
            'title' => $this->requiredString($config, 'title', 'The title'),
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'assignee' => $this->optionalId($config, 'assignee_id', 'The assignee'),
            'due_date' => $this->date($config, 'due_date'),
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapeBug(Cast::array(data_get($bug, 'issues.0') ?? $bug));
    }
}
