<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleCalendar\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_calendar_quick_add_event', category: 'google_calendar')]
class GoogleCalendarQuickAddEventNode extends AbstractGoogleCalendarNode
{
    public function name(): string
    {
        return 'Google Calendar: Quick Add Event';
    }

    public function description(): string
    {
        return 'Creates an event from a sentence, such as "Lunch with Ada tomorrow at noon".';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['text'],
            'properties' => [
                ...$this->credentialFields(),
                'calendar_id' => Field::dynamic('Calendar', 'google_calendar.calendars', 'Defaults to your primary calendar.', 'primary'),
                'text' => Field::textarea('Event text', 'Google works out the title, date and time from it.', 'Dentist next Tuesday 3pm'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, $this->eventsPath($config).'/quickAdd?'.http_build_query(['text' => Cast::string($config['text'])]), $config);
    }
}
