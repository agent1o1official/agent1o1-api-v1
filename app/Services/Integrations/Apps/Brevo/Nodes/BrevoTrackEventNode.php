<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;

#[AsNode(type: 'brevo_track_event', category: 'brevo')]
class BrevoTrackEventNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Track Event';
    }

    public function description(): string
    {
        return 'Records an event for a contact (a purchase, a signup) that Brevo automations can start from.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['event_name', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'event_name' => Field::text('Event name', null, 'order_placed'),
                'email' => Field::text('Contact email', null, 'ada@example.com'),
                'properties' => Field::json('Event properties (JSON)', 'Details of the event, e.g. {"total": 49}.'),
                'contact_properties' => Field::advanced(Field::json('Contact fields (JSON)', 'Set on the contact too, e.g. {"FIRSTNAME": "Ada"}.')),
                'time' => Field::advanced(Field::datetime('When it happened', 'Leave empty for now.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $name = $this->requiredString($config, 'event_name', 'The event name');

        $this->brevo($context, $config, 'POST', '/events', [
            'event_name' => $name,
            'event_date' => filled($config['time'] ?? null) ? Date::parse(Cast::string($config['time']))->utc()->toIso8601String() : null,
            'identifiers' => ['email_id' => $this->email($config)],
            'contact_properties' => $this->decoded($config['contact_properties'] ?? null, 'The contact fields'),
            'event_properties' => $this->decoded($config['properties'] ?? null, 'The event properties'),
        ]);

        return ['tracked' => true, 'event' => $name, 'email' => $this->email($config)];
    }
}
