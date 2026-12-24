<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_create_list', category: 'clickup')]
class ClickUpCreateListNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: Create List';
    }

    public function description(): string
    {
        return 'Creates a list in a folder, or straight in a space.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['space_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                'space_id' => Field::dynamic('Space', 'clickup.spaces', null, 'Marketing', dependsOn: ['workspace_id']),
                'folder_id' => Field::advanced(Field::dynamic('Folder', 'clickup.folders', 'Leave empty to put it straight in the space.', 'Campaigns', dependsOn: ['space_id'])),
                'name' => Field::text('Name', null, 'Q2 launch'),
                'content' => Field::textarea('Description'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $path = filled($config['folder_id'] ?? null) ? '/folder/'.$this->numericId($config, 'folder_id', 'The folder').'/list' : '/space/'.$this->numericId($config, 'space_id', 'The space').'/list';
        $list = $this->clickup($context, $config, 'POST', $path, [], ['name' => $this->requiredString($config, 'name', 'The name'), 'content' => filled($config['content'] ?? null) ? Cast::string($config['content']) : null]);

        return ['id' => $list['id'] ?? null, 'name' => $list['name'] ?? null];
    }
}
