<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Calendly\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'calendly_get_event', category: 'calendly')]
class CalendlyGetEventNode extends AbstractCalendlyNode
{
    public function name(): string
    {
        return 'Calendly: Get Event';
    }

    public function description(): string
    {
        return 'Gets one booked meeting’s details: when, where, who is hosting and whether it was cancelled.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['event'],
            'properties' => [
                ...$this->credentialFields(),
                'event' => Field::text('Meeting', 'The event ID, or its whole address, from List Scheduled Events.', 'a1b2c3d4-0000-0000-0000-000000000000'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->idFrom($config, 'event', 'a booked meeting');

        return $this->shapeEvent(Cast::array($this->call($context, $config, 'GET', self::API_URL."/scheduled_events/{$id}")['resource'] ?? []));
    }
}
