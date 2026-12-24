<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Calendly\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Carbon\CarbonImmutable;

#[AsNode(type: 'calendly_list_scheduled_events', category: 'calendly')]
class CalendlyListScheduledEventsNode extends AbstractCalendlyNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Calendly: List Scheduled Events';
    }

    public function description(): string
    {
        return 'Lists the meetings people have booked with you, by date and status. As a trigger it starts the flow for each new booking.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'status' => Field::select('Status', ['active' => 'Booked', 'canceled' => 'Cancelled'], null, 'active'),
                'from' => Field::datetime('From', 'Meetings starting at or after this. Leave empty for now.'),
                'until' => Field::datetime('Until', 'Meetings starting before this. Leave empty for no limit.'),
                'limit' => Field::integer('Most meetings', null, 50, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $me = $this->me($context, $config);

        $body = $this->call($context, $config, 'GET', self::API_URL.'/scheduled_events', query: [
            'user' => $me['uri'],
            'status' => ($config['status'] ?? 'active') === 'canceled' ? 'canceled' : 'active',
            'min_start_time' => filled($config['from'] ?? null) ? $this->iso($config['from']) : now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'max_start_time' => filled($config['until'] ?? null) ? $this->iso($config['until']) : null,
            'count' => max(1, min(100, Cast::int($config['limit'] ?? 50))),
            'sort' => 'start_time:asc',
        ]);

        $events = array_map(fn (mixed $event): array => $this->shapeEvent(Cast::array($event)), (array) ($body['collection'] ?? []));

        return ['events' => $events, 'count' => count($events)];
    }

    private function iso(mixed $value): string
    {
        return $this->utcFromAny($value)->format('Y-m-d\TH:i:s\Z');
    }

    private function utcFromAny(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse(Cast::string($value))->utc();
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'events' => ['title' => 'Meetings', 'description' => 'Each: event_id, name, status, start_time, end_time, join_url, invitees and hosts.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }

    protected function triggerItemsPath(): ?string
    {
        return 'events';
    }

    public function triggerItemId(array $item): string
    {
        return Cast::string($item['event_id'] ?? '');
    }

    public function triggerName(): string
    {
        return 'Calendly: New booking';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when someone books a meeting with you, so you can prepare, notify the team or add them to your CRM.';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'status' => 'active', 'from' => now()->toIso8601String(), 'until' => null, 'limit' => 100];
    }

    public function triggerPollMinutes(): int
    {
        return 5;
    }
}
