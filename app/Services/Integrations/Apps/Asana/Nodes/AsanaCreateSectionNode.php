<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_create_section', category: 'asana')]
class AsanaCreateSectionNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Create Section';
    }

    public function description(): string
    {
        return 'Adds a section (column) to a project.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                'project_id' => $this->projectField(),
                'name' => Field::text('Name', null, 'In review'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $section = (array) $this->asana($context, $config, 'POST', '/projects/'.$this->gid($config, 'project_id', 'The project').'/sections', [], ['name' => $this->requiredString($config, 'name', 'The name')])['data'];

        return ['id' => $section['gid'] ?? null, 'name' => $section['name'] ?? null];
    }
}
