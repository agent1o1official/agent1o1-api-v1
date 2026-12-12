<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleCalendar\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_calendar_list_cancelled_events', category: 'google_calendar')]
class GoogleCalendarListCancelledEventsNode extends AbstractGoogleCalendarNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    /**
     * How far back a poll looks for cancellations since it last ran.
     */
    private const int TRIGGER_WINDOW_MINUTES = 360;

    public function name(): string
    {
        return 'Google Calendar: List Cancelled Events';
    }

    public function description(): string
    {
        return 'Lists events that were cancelled or deleted lately.';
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
                'calendar_id' => Field::dynamic('Calendar', 'google_calendar.calendars', 'Defaults to your primary calendar.', 'primary'),
                'cancelled_within_minutes' => Field::integer('Cancelled within (minutes)', 'Only events cancelled this recently.', 60, 1, 43200),
                'max_results' => Field::integer('Max results', null, 50, 1, 250),
            ],
        ];
    }

    /**
     * Cancelled events are only returned when asked for, along with everything
     * else changed in the window; the cancelled ones are picked out.
     */
    public function execute(NodeContext $context, array $config): array
    {
        $events = $this->listEvents($context, [
            ...$config,
            'ignore_time_min' => true,
            'single_events' => false,
            'show_deleted' => true,
            'order_by' => 'updated',
            'updated_min' => now()->subMinutes(Cast::int($config['cancelled_within_minutes'] ?? 60))->toRfc3339String(),
        ]);

        return ['items' => array_values(array_filter(
            (array) ($events['items'] ?? []),
            fn (mixed $event): bool => is_array($event) && ($event['status'] ?? null) === 'cancelled',
        ))];
    }

    /**
     * Where the item list sits in execute()'s output.
     */
    protected function triggerItemsPath(): ?string
    {
        return 'items';
    }

    /**
     * An event is cancelled once; its id and the time it changed keep a
     * recurring series' cancelled instances apart.
     */
    public function triggerItemId(array $item): string
    {
        return isset($item['id']) ? Cast::string($item['id']).':cancelled:'.Cast::string($item['updated'] ?? '') : '';
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Google Calendar: Event cancelled';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when an event is cancelled or deleted.';
    }

    /**
     * Read the cancellations since the poll last ran.
     */
    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'cancelled_within_minutes' => self::TRIGGER_WINDOW_MINUTES, 'max_results' => 250];
    }

    /**
     * The default minutes between polls when used as a trigger.
     */
    public function triggerPollMinutes(): int
    {
        return 5;
    }
}
