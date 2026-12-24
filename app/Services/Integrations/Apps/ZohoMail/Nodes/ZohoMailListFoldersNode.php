<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_mail_list_folders', category: 'zoho_mail')]
class ZohoMailListFoldersNode extends AbstractZohoMailNode
{
    public function name(): string
    {
        return 'Zoho Mail: List Folders';
    }

    public function description(): string
    {
        return 'Lists the folders of the mail account, with their ids.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $folders = (array) ($this->account($context, $config, 'GET', '/folders')['data'] ?? []);

        return ['folders' => array_map(fn (array $folder): array => ['id' => isset($folder['folderId']) ? Cast::string($folder['folderId']) : null, 'name' => $folder['folderName'] ?? null, 'type' => $folder['folderType'] ?? null, 'path' => $folder['path'] ?? null, 'unread' => isset($folder['unreadCount']) ? Cast::int($folder['unreadCount']) : null, 'messages' => isset($folder['messageCount']) ? Cast::int($folder['messageCount']) : null], array_values(array_filter($folders, is_array(...)))), 'count' => count($folders)];
    }
}
