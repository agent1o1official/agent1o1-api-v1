<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_drive_rename_file', category: 'google_drive')]
class GoogleDriveRenameFileNode extends AbstractGoogleDriveNode
{
    public function name(): string
    {
        return 'Google Drive: Rename File';
    }

    public function description(): string
    {
        return 'Changes the name and, optionally, the description of a file or folder.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['file_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'file_id' => Field::dynamic('File', 'google_drive.files', 'Pick a file, or enter a Drive file ID.', '1AbCdEfGhIjKlMnOp'),
                'name' => Field::text('New name', null, 'Final report'),
                'description' => Field::textarea('Description', 'Leave empty to keep the current description.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $description = trim(Cast::string($config['description'] ?? ''));

        return $this->patch(
            $context,
            '/files/'.rawurlencode(Cast::string($config['file_id'])).'?supportsAllDrives=true&fields='.rawurlencode(self::FILE_FIELDS),
            $config,
            array_filter(['name' => $config['name'], 'description' => $description !== '' ? $description : null]),
        );
    }
}
