<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_drive_delete_file', category: 'google_drive')]
class GoogleDriveDeleteFileNode extends AbstractGoogleDriveNode
{
    public function name(): string
    {
        return 'Google Drive: Delete File';
    }

    public function description(): string
    {
        return 'Deletes a file from Google Drive.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['file_id'],
            'properties' => [
                ...$this->credentialFields(),
                'file_id' => Field::dynamic('File', 'google_drive.files', 'Pick a file, or enter a Drive file ID.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->delete($context, '/files/'.Cast::string($config['file_id']), $config);
    }
}
