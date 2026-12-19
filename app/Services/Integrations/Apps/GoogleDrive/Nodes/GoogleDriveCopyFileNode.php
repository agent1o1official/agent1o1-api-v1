<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_drive_copy_file', category: 'google_drive')]
class GoogleDriveCopyFileNode extends AbstractGoogleDriveNode
{
    public function name(): string
    {
        return 'Google Drive: Copy File';
    }

    public function description(): string
    {
        return 'Makes a copy of a file, for example to fill in a template.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['file_id'],
            'properties' => [
                ...$this->credentialFields(),
                'file_id' => Field::dynamic('File', 'google_drive.files', 'Pick the file to copy, or enter a Drive file ID.', '1AbCdEfGhIjKlMnOp'),
                'name' => Field::text('Name of the copy', 'Leave empty to use "Copy of ..." and the original name.', 'Contract - Acme'),
                'parent_id' => Field::dynamic('Folder for the copy', 'google_drive.folders', 'Leave empty to keep it next to the original.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $parent = trim(Cast::string($config['parent_id'] ?? ''));
        $name = trim(Cast::string($config['name'] ?? ''));

        return $this->post(
            $context,
            '/files/'.rawurlencode(Cast::string($config['file_id'])).'/copy?supportsAllDrives=true&fields='.rawurlencode(self::FILE_FIELDS),
            $config,
            array_filter([
                'name' => $name !== '' ? $name : null,
                'parents' => $parent !== '' ? [$parent] : null,
            ]),
        );
    }
}
