<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_list_events', category: 'outlook')]
class OutlookListEventsNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: List Events';
    }

    public function description(): string
    {
        return 'Lists calendar events between two times (the next 7 days by default).';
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
                'time_min' => Field::datetime('From', 'Defaults to now.'),
                'time_max' => Field::datetime('Until', 'Defaults to 7 days after From.'),
                'max_results' => Field::integer('Max results', null, 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $from = now()->parse(Cast::string($config['time_min'] ?? now()->toIso8601String()))->utc();
        $until = filled($config['time_max'] ?? null) ? now()->parse(Cast::string($config['time_max']))->utc() : $from->copy()->addDays(7);

        return $this->get($context, '/me/calendarView', $config, [
            'startDateTime' => $from->toIso8601String(),
            'endDateTime' => $until->toIso8601String(),
            '$orderby' => 'start/dateTime',
            '$top' => min(Cast::int($config['max_results'] ?? 25), 100),
            '$select' => 'id,subject,bodyPreview,start,end,attendees,organizer,webLink,isCancelled,isOnlineMeeting,onlineMeeting,location',
        ]);
    }
}
