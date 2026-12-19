<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

use App\Contracts\Knowledge\KnowledgeReader;
use App\Data\Knowledge\KnowledgeBatch;
use App\Data\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Integrations\Nodes\Cast;
use Throwable;

/** Read the files in a folder, or whose names match, changed since the last sync, as text. */
final class GoogleDriveReader implements KnowledgeReader
{
    use ReadsThroughNodes;

    public function configRules(): array
    {
        return [
            'config.folder_id' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_-]+$/'],
            'config.name_contains' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** Read the changed files; a file that can't be exported as text is skipped. */
    public function read(KnowledgeSource $source, int $limit): KnowledgeBatch
    {
        $startedAt = now()->toRfc3339String();
        $folder = Cast::string($source->config['folder_id'] ?? null);
        $name = Cast::string($source->config['name_contains'] ?? null);
        $query = implode(' and ', array_filter([
            'trashed = false',
            "mimeType != 'application/vnd.google-apps.folder'",
            $folder !== '' ? "'{$folder}' in parents" : null,
            $name !== '' ? "name contains '".str_replace(['\\', "'"], ['', "\\'"], $name)."'" : null,
            $source->sync_cursor !== null ? "modifiedTime > '{$source->sync_cursor}'" : null,
        ]));

        $files = Cast::rows($this->node($source, 'google_drive_list_files', ['query' => $query, 'page_size' => $limit])['files'] ?? []);
        $documents = [];

        foreach ($files as $file) {
            try {
                $export = $this->node($source, 'google_drive_export_file', ['file_id' => $file['id'] ?? '']);
            } catch (Throwable) {
                continue;
            }

            $documents[] = new KnowledgeDocument(Cast::string($file['id'] ?? ''), Cast::string($export['name'] ?? $file['name'] ?? '') ?: 'Untitled', Cast::string($export['content'] ?? ''), Cast::string($export['url'] ?? '') ?: null);
        }

        return new KnowledgeBatch($documents, count($files) < $limit ? $startedAt : null);
    }
}
