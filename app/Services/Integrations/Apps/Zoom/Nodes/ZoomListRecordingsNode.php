<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoom\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoom_list_recordings', category: 'zoom')]
class ZoomListRecordingsNode extends AbstractZoomNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    private const int TRIGGER_WINDOW_DAYS = 14;

    public function name(): string
    {
        return 'Zoom: List Recordings';
    }

    public function description(): string
    {
        return 'Lists your cloud recordings, newest first. As a trigger it starts the flow when a new recording is ready.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'from' => Field::datetime('From', 'Leave empty for the last 30 days.'),
                'limit' => Field::integer('Most recordings', null, 30, 1, 300),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $from = filled($config['from'] ?? null) ? $this->utc($config['from'], null, 'The start date') : now()->subDays(30)->toImmutable();

        $body = $this->call($context, $config, 'GET', self::API_URL.'/users/me/recordings', query: [
            'from' => $from->format('Y-m-d'),
            'to' => now()->addDay()->format('Y-m-d'),
            'page_size' => max(1, min(300, Cast::int($config['limit'] ?? 30))),
        ]);

        $recordings = array_map(fn (array $meeting): array => [
            'meeting_id' => isset($meeting['id']) ? Cast::string(data_get($meeting, 'id')) : null,
            'uuid' => data_get($meeting, 'uuid'),
            'topic' => data_get($meeting, 'topic'),
            'started_at' => data_get($meeting, 'start_time'),
            'duration' => data_get($meeting, 'duration'),
            'share_url' => data_get($meeting, 'share_url'),
            'has_transcript' => collect((array) (data_get($meeting, 'recording_files') ?? []))->contains(fn (mixed $file): bool => (data_get($file, 'file_type') ?? '') === 'TRANSCRIPT'),
            'files' => array_map(fn (mixed $file): array => ['type' => data_get($file, 'file_type'), 'kind' => data_get($file, 'recording_type'), 'size' => data_get($file, 'file_size'), 'status' => data_get($file, 'status')], (array) (data_get($meeting, 'recording_files') ?? [])),
        ], Cast::rows($body['meetings'] ?? []));

        return ['recordings' => $recordings, 'count' => count($recordings)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'recordings' => ['title' => 'Recordings', 'description' => 'Each: meeting_id, topic, started_at, duration, share_url, has_transcript and files.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }

    protected function triggerItemsPath(): ?string
    {
        return 'recordings';
    }

    public function triggerItemId(array $item): string
    {
        return Cast::string($item['uuid'] ?? $item['meeting_id'] ?? '');
    }

    public function triggerName(): string
    {
        return 'Zoom: New recording';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a Zoom meeting’s cloud recording is ready, for example to fetch the transcript and write the meeting notes.';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'from' => now()->subDays(self::TRIGGER_WINDOW_DAYS)->toIso8601String(), 'limit' => 100];
    }

    public function triggerPollMinutes(): int
    {
        return 10;
    }

    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
