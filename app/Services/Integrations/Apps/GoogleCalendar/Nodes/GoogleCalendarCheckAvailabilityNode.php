<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleCalendar\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Arr;

#[AsNode(type: 'google_calendar_check_availability', category: 'google_calendar')]
class GoogleCalendarCheckAvailabilityNode extends AbstractGoogleCalendarNode
{
    public function name(): string
    {
        return 'Google Calendar: Check Availability';
    }

    public function description(): string
    {
        return 'Returns the busy time slots of one or more calendars in a time window.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['time_min', 'time_max'],
            'properties' => [
                ...$this->credentialFields(),
                'time_min' => Field::datetime('From'),
                'time_max' => Field::datetime('Until'),
                'calendar_ids' => Field::dynamic('Calendars', 'google_calendar.calendars', 'Defaults to your primary calendar. Other people\'s calendars work if they share free/busy with you.', 'primary', multiple: true, type: 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $ids = array_values(array_filter(Cast::strings(Arr::wrap($config['calendar_ids'] ?? [])))) ?: ['primary'];

        $response = $this->post($context, '/freeBusy', $config, [
            'timeMin' => $config['time_min'],
            'timeMax' => $config['time_max'],
            'items' => array_map(fn (string $id): array => ['id' => $id], $ids),
        ]);

        $calendars = [];

        foreach ((array) ($response['calendars'] ?? []) as $id => $calendar) {
            $calendars[$id] = [
                'busy' => array_values((array) (data_get($calendar, 'busy') ?? [])),
                'errors' => array_values((array) (data_get($calendar, 'errors') ?? [])),
            ];
        }

        return [
            'calendars' => $calendars,
            'is_free' => collect($calendars)->every(fn (array $calendar): bool => $calendar['busy'] === [] && $calendar['errors'] === []),
        ];
    }
}
