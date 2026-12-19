<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_drive_upload_file', category: 'google_drive')]
class GoogleDriveUploadFileNode extends AbstractGoogleDriveNode
{
    public function name(): string
    {
        return 'Google Drive: Upload File';
    }

    public function description(): string
    {
        return 'Creates a text file (a note, CSV, JSON or HTML page) in Drive.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name', 'content'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('File name', 'Include the extension.', 'report.csv'),
                'content' => Field::textarea('File content', 'The text the file holds.'),
                'mime_type' => Field::select('File type', [
                    'text/plain' => 'Plain text',
                    'text/csv' => 'CSV',
                    'application/json' => 'JSON',
                    'text/html' => 'HTML',
                    'text/markdown' => 'Markdown',
                ], null, 'text/plain'),
                'parent_id' => Field::dynamic('Folder', 'google_drive.folders', 'Leave empty to save it in My Drive.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $parent = trim(Cast::string($config['parent_id'] ?? ''));
        $mimeType = Cast::string($config['mime_type'] ?? 'text/plain');

        return $this->upload($context, $config, array_filter([
            'name' => $config['name'],
            'mimeType' => $mimeType,
            'parents' => $parent !== '' ? [$parent] : null,
        ]), Cast::string($config['content']), $mimeType);
    }
}
