<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\MicrosoftTeams\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'microsoft_teams_list_meetings', category: 'microsoft_teams')]
class MicrosoftTeamsListMeetingsNode extends AbstractMicrosoftTeamsNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Microsoft Teams: List Meetings';
    }

    public function description(): string
    {
        return 'Lists Teams meetings on your calendar over the coming days. As a trigger it starts the flow for each new one.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'days' => Field::integer('Look ahead (days)', null, 7, 1, 60),
                'limit' => Field::integer('Most meetings', null, 50, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $now = now()->utc();

        $body = $this->call($context, $config, 'GET', self::API_URL.'/me/calendarView', query: [
            'startDateTime' => $now->format('Y-m-d\TH:i:s\Z'),
            'endDateTime' => $now->copy()->addDays(max(1, min(60, Cast::int($config['days'] ?? 7))))->format('Y-m-d\TH:i:s\Z'),
            '$top' => 200,
            '$orderby' => 'start/dateTime',
            '$select' => 'id,subject,start,end,organizer,attendees,onlineMeeting,isOnlineMeeting,onlineMeetingProvider,isCancelled,webLink',
        ]);

        $meetings = collect((array) ($body['value'] ?? []))
            ->filter(fn (mixed $event): bool => (bool) (data_get($event, 'isOnlineMeeting') ?? false) && (data_get($event, 'onlineMeetingProvider') ?? '') === 'teamsForBusiness' && ! (data_get($event, 'isCancelled') ?? false))
            ->take(max(1, min(200, Cast::int($config['limit'] ?? 50))))
            ->map(fn (mixed $event): array => $this->shapeMeeting(Cast::array($event)))
            ->values()
            ->all();

        return ['meetings' => $meetings, 'count' => count($meetings)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'meetings' => ['title' => 'Meetings', 'description' => 'Each: meeting_id, subject, start_time, end_time, join_url, organizer and attendees.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }

    protected function triggerItemsPath(): ?string
    {
        return 'meetings';
    }

    public function triggerItemId(array $item): string
    {
        return Cast::string($item['meeting_id'] ?? '');
    }

    public function triggerName(): string
    {
        return 'Microsoft Teams: New meeting';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a Teams meeting is added to your calendar, so you can prepare a brief or tell your team.';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'days' => 30, 'limit' => 200];
    }
}
