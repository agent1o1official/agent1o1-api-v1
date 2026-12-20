<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\CalCom\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'cal_com_list_event_types', category: 'cal_com')]
class CalComListEventTypesNode extends AbstractCalComNode
{
    public function name(): string
    {
        return 'Cal.com: List Event Types';
    }

    public function description(): string
    {
        return 'Lists the kinds of meeting people can book with you, with their numbers and lengths.';
    }

    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => [], 'properties' => [...$this->credentialFields()]];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = $this->call($context, $config, 'GET', self::API_URL.'/event-types', headers: $this->version(self::EVENT_TYPES_VERSION));

        $types = array_map(fn (mixed $type): array => [
            'event_type_id' => data_get($type, 'id'),
            'title' => data_get($type, 'title'),
            'slug' => data_get($type, 'slug'),
            'duration' => data_get($type, 'lengthInMinutes') ?? data_get($type, 'length'),
            'description' => data_get($type, 'description'),
            'hidden' => (bool) (data_get($type, 'hidden') ?? false),
        ], (array) ($body['data'] ?? []));

        return ['event_types' => $types, 'count' => count($types)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'event_types' => ['title' => 'Meeting types', 'description' => 'Each: event_type_id, title, slug, duration, description and hidden.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }
}
