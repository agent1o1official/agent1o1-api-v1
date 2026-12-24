<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Calendly\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'calendly_cancel_event', category: 'calendly')]
class CalendlyCancelEventNode extends AbstractCalendlyNode
{
    public function name(): string
    {
        return 'Calendly: Cancel Event';
    }

    public function description(): string
    {
        return 'Cancels a booked meeting and tells the invitees why. Calendly may limit this to paid plans.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['event'],
            'properties' => [
                ...$this->credentialFields(),
                'event' => Field::text('Meeting', 'The event ID, or its whole address.', 'a1b2c3d4-0000-0000-0000-000000000000'),
                'reason' => Field::textarea('Reason', 'Shown to the invitees.', 'Something came up; we will send a new time shortly.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->idFrom($config, 'event', 'a booked meeting');
        $reason = trim(Cast::string($config['reason'] ?? ''));

        $this->call($context, $config, 'POST', self::API_URL."/scheduled_events/{$id}/cancellation", array_filter(['reason' => $reason !== '' ? mb_substr($reason, 0, 10000) : null], fn (mixed $value): bool => $value !== null) ?: ['reason' => '']);

        return ['event_id' => $id, 'cancelled' => true];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'event_id' => ['title' => 'Event ID', 'description' => 'The meeting cancelled.'],
                'cancelled' => ['title' => 'Cancelled', 'description' => 'True when it was cancelled.'],
            ],
        ];
    }
}
