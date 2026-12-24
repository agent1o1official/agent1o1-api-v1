<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleCalendar\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_calendar_list_calendars', category: 'google_calendar')]
class GoogleCalendarListCalendarsNode extends AbstractGoogleCalendarNode
{
    public function name(): string
    {
        return 'Google Calendar: List Calendars';
    }

    public function description(): string
    {
        return 'Lists the calendars the account can see.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'max_results' => Field::integer('Max results', null, 50, 1, 250),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, '/users/me/calendarList', $config, ['maxResults' => $config['max_results'] ?? 50]);

        return [
            'calendars' => array_map(fn (array $calendar): array => [
                'id' => $calendar['id'] ?? null,
                'name' => $calendar['summaryOverride'] ?? $calendar['summary'] ?? null,
                'primary' => (bool) ($calendar['primary'] ?? false),
                'time_zone' => $calendar['timeZone'] ?? null,
                'access_role' => $calendar['accessRole'] ?? null,
            ], Cast::rows($response['items'] ?? [])),
        ];
    }
}
