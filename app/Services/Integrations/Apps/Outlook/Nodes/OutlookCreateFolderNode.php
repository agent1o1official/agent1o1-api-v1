<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_create_folder', category: 'outlook')]
class OutlookCreateFolderNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Create Mail Folder';
    }

    public function description(): string
    {
        return 'Creates a mail folder, at the top level or inside another.';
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
                'name' => Field::text('Name', null, 'Clients'),
                'parent' => Field::advanced(Field::dynamic('Inside folder', 'outlook.folders', 'Leave empty for the top level.', 'inbox')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $name = $this->requiredText($config, 'name', 'The name');
        $path = filled($config['parent'] ?? null) ? '/me/mailFolders/'.rawurlencode(trim(Cast::string($config['parent']))).'/childFolders' : '/me/mailFolders';
        $folder = $this->post($context, $path, $config, ['displayName' => $name]);

        return ['id' => $folder['id'] ?? null, 'name' => $folder['displayName'] ?? $name, 'parent_id' => $folder['parentFolderId'] ?? null];
    }
}
