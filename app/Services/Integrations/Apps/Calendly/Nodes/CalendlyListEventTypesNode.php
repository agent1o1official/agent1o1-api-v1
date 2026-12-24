<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Calendly\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'calendly_list_event_types', category: 'calendly')]
class CalendlyListEventTypesNode extends AbstractCalendlyNode
{
    public function name(): string
    {
        return 'Calendly: List Event Types';
    }

    public function description(): string
    {
        return 'Lists the kinds of meeting people can book with you, with their length and booking page.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'active_only' => Field::boolean('Only those open for booking', null, true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = $this->call($context, $config, 'GET', self::API_URL.'/event_types', query: [
            'user' => $this->me($context, $config)['uri'],
            'active' => (bool) ($config['active_only'] ?? true) ? 'true' : null,
            'count' => 100,
        ]);

        $types = array_map(fn (mixed $type): array => [
            'event_type_id' => basename(Cast::string(data_get($type, 'uri') ?? '')) ?: null,
            'uri' => data_get($type, 'uri'),
            'name' => data_get($type, 'name'),
            'duration' => data_get($type, 'duration'),
            'active' => (bool) (data_get($type, 'active') ?? false),
            'booking_url' => data_get($type, 'scheduling_url'),
            'description' => data_get($type, 'description_plain'),
        ], (array) ($body['collection'] ?? []));

        return ['event_types' => $types, 'count' => count($types)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'event_types' => ['title' => 'Meeting types', 'description' => 'Each: event_type_id, uri, name, duration, active, booking_url and description.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }
}
