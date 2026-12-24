<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_drive_create_folder', category: 'google_drive')]
class GoogleDriveCreateFolderNode extends AbstractGoogleDriveNode
{
    public function name(): string
    {
        return 'Google Drive: Create Folder';
    }

    public function description(): string
    {
        return 'Creates a folder, in My Drive or inside another folder.';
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
                'name' => Field::text('Folder name', null, 'Invoices 2026'),
                'parent_id' => Field::dynamic('Parent folder', 'google_drive.folders', 'Leave empty to create it in My Drive.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $parent = trim(Cast::string($config['parent_id'] ?? ''));

        return $this->post($context, '/files?supportsAllDrives=true&fields='.rawurlencode(self::FILE_FIELDS), $config, array_filter([
            'name' => $config['name'],
            'mimeType' => 'application/vnd.google-apps.folder',
            'parents' => $parent !== '' ? [$parent] : null,
        ]));
    }
}
