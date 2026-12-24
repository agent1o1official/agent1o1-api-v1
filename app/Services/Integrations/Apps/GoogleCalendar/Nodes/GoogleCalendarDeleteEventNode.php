<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleCalendar\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_calendar_delete_event', category: 'google_calendar')]
class GoogleCalendarDeleteEventNode extends AbstractGoogleCalendarNode
{
    public function name(): string
    {
        return 'Google Calendar: Delete Event';
    }

    public function description(): string
    {
        return 'Deletes an event from a calendar.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['event_id'],
            'properties' => [
                ...$this->credentialFields(),
                'calendar_id' => Field::dynamic('Calendar', 'google_calendar.calendars', 'Defaults to your primary calendar.', 'primary'),
                'event_id' => Field::dynamic('Event', 'google_calendar.events', 'Pick an upcoming event, or map an event ID.', uses: ['calendar_id']),
                'send_updates' => Field::advanced(Field::select('Tell guests', [
                    'all' => 'Everyone',
                    'externalOnly' => 'Guests outside your organisation',
                    'none' => 'Nobody',
                ], null, 'none')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $calendarId = Cast::string($config['calendar_id'] ?? '') ?: 'primary';

        return $this->delete(
            $context,
            '/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode(Cast::string($config['event_id'])),
            $config,
            ['sendUpdates' => Cast::string($config['send_updates'] ?? 'none')],
        );
    }
}
