<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoom\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoom_update_meeting', category: 'zoom')]
class ZoomUpdateMeetingNode extends AbstractZoomNode
{
    public function name(): string
    {
        return 'Zoom: Update Meeting';
    }

    public function description(): string
    {
        return 'Changes a meeting’s topic, time, length or agenda. Only what you fill in changes; the join link stays the same.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['meeting_id'],
            'properties' => [
                ...$this->credentialFields(),
                'meeting_id' => Field::text('Meeting ID', null, '85012345678'),
                'topic' => Field::text('New topic'),
                'start_at' => Field::datetime('New start time'),
                'timezone' => Field::text('Timezone', 'How to read the new start time. Defaults to UTC.', 'Europe/London'),
                'duration' => Field::integer('New length (minutes)', null, null, 1, 1440),
                'agenda' => Field::textarea('New agenda'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->meetingId($config);

        $changes = array_filter([
            'topic' => filled($config['topic'] ?? null) ? mb_substr(trim(Cast::string($config['topic'])), 0, 200) : null,
            'start_time' => filled($config['start_at'] ?? null) ? $this->utc($config['start_at'], Cast::string($config['timezone'] ?? '') ?: null, 'The new start time')->format('Y-m-d\TH:i:s\Z') : null,
            'timezone' => filled($config['start_at'] ?? null) ? 'UTC' : null,
            'duration' => filled($config['duration'] ?? null) ? $this->minutes($config['duration']) : null,
            'agenda' => filled($config['agenda'] ?? null) ? mb_substr(trim(Cast::string($config['agenda'])), 0, 2000) : null,
        ], fn (mixed $value): bool => $value !== null);

        if ($changes === []) {
            throw new InvalidArgumentException('Fill in at least one thing to change.');
        }

        $this->call($context, $config, 'PATCH', self::API_URL."/meetings/{$id}", $changes);

        // Zoom answers an update with no body, so read it back.
        return $this->shapeMeeting($this->call($context, $config, 'GET', self::API_URL."/meetings/{$id}"));
    }
}
