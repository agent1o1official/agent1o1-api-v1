<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_sections', category: 'asana')]
class AsanaListSectionsNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: List Sections';
    }

    public function description(): string
    {
        return 'Lists the sections (columns) of a project.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project_id'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                'project_id' => $this->projectField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $sections = $this->listAll($context, $config, '/projects/'.$this->gid($config, 'project_id', 'The project').'/sections', ['opt_fields' => 'name'], 100);

        return ['sections' => array_map(fn (array $section): array => ['id' => $section['gid'] ?? null, 'name' => $section['name'] ?? null], $sections), 'count' => count($sections)];
    }
}
