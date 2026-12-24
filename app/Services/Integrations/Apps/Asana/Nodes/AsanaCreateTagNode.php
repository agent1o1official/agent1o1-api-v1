<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_create_tag', category: 'asana')]
class AsanaCreateTagNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Create Tag';
    }

    public function description(): string
    {
        return 'Creates a tag in a workspace.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                'name' => Field::text('Name', null, 'Urgent'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tag = (array) $this->asana($context, $config, 'POST', '/tags', [], ['name' => $this->requiredString($config, 'name', 'The name'), 'workspace' => $this->workspace($context, $config)])['data'];

        return ['id' => $tag['gid'] ?? null, 'name' => $tag['name'] ?? null];
    }
}
