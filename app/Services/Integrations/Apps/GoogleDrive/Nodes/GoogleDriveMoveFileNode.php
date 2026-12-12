<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_drive_move_file', category: 'google_drive')]
class GoogleDriveMoveFileNode extends AbstractGoogleDriveNode
{
    public function name(): string
    {
        return 'Google Drive: Move File';
    }

    public function description(): string
    {
        return 'Moves a file or folder into another folder.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['file_id', 'destination_id'],
            'properties' => [
                ...$this->credentialFields(),
                'file_id' => Field::dynamic('File', 'google_drive.files', 'Pick the file to move, or enter a Drive file ID.', '1AbCdEfGhIjKlMnOp'),
                'destination_id' => Field::dynamic('Move to folder', 'google_drive.folders', 'The folder it ends up in.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = rawurlencode(Cast::string($config['file_id']));
        $current = $this->get($context, "/files/{$id}", $config, ['fields' => 'parents', 'supportsAllDrives' => 'true']);

        $query = http_build_query(array_filter([
            'addParents' => $config['destination_id'],
            'removeParents' => implode(',', Cast::strings($current['parents'] ?? [])) ?: null,
            'supportsAllDrives' => 'true',
            'fields' => self::FILE_FIELDS,
        ]));

        return $this->patch($context, "/files/{$id}?{$query}", $config);
    }
}
