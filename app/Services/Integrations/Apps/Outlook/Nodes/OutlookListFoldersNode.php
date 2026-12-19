<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_list_folders', category: 'outlook')]
class OutlookListFoldersNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: List Mail Folders';
    }

    public function description(): string
    {
        return 'Lists the mail folders with their unread and total counts.';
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
                'parent' => Field::advanced(Field::dynamic('Inside folder', 'outlook.folders', 'Leave empty for the top level.', 'inbox')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $path = filled($config['parent'] ?? null) ? '/me/mailFolders/'.rawurlencode(trim(Cast::string($config['parent']))).'/childFolders' : '/me/mailFolders';
        $found = $this->get($context, $path, $config, ['$top' => 100]);
        $folders = array_map(fn (array $folder): array => ['id' => $folder['id'] ?? null, 'name' => $folder['displayName'] ?? null, 'unread' => $folder['unreadItemCount'] ?? null, 'total' => $folder['totalItemCount'] ?? null, 'children' => $folder['childFolderCount'] ?? null], array_values(array_filter((array) ($found['value'] ?? []), is_array(...))));

        return ['folders' => $folders, 'count' => count($folders)];
    }
}
