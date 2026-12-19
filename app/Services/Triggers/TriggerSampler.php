<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Enums\Triggers\TriggerType;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use InvalidArgumentException;

/** Show what a trigger would hand a run, so fields can be mapped before it has run. */
final readonly class TriggerSampler
{
    public function __construct(private PollReader $reader) {}

    /**
     * Get a few of the newest items, newest first, as a run would receive them.
     *
     * @return list<array{id: string, payload: array<string, mixed>}>
     *
     * @throws InvalidArgumentException when the trigger starts by hand
     * @throws ConnectorFailed when the account can't be used
     */
    public function sample(Trigger $trigger, int $limit = 5): array
    {
        $limit = max(1, min($limit, 10));

        return match ($trigger->type) {
            TriggerType::Webhook => array_values($trigger->events()->whereNotNull('payload')->latest()->limit($limit)->get()
                ->map(fn (TriggerEvent $event): array => ['id' => $event->delivery_id ?? $event->id, 'payload' => $event->payload ?? []])
                ->all()),
            TriggerType::Schedule => [['id' => 'schedule', 'payload' => ['scheduled_at' => ($trigger->next_run_at ?? now())->toIso8601String()]]],
            TriggerType::Polling => $this->polled($trigger, $limit),
            TriggerType::Manual => throw new InvalidArgumentException('This trigger starts by hand, so it has no sample.'),
        };
    }

    /**
     * Read the source as a sample and expand the newest items.
     *
     * @return list<array{id: string, payload: array<string, mixed>}>
     */
    private function polled(Trigger $trigger, int $limit): array
    {
        $polled = $this->reader->read($trigger, forSample: true);
        $samples = [];

        foreach (array_slice(array_reverse($polled->items), 0, $limit) as $item) {
            $samples[] = ['id' => ($polled->idOf)($item), 'payload' => ($polled->expand)($item)];
        }

        return $samples;
    }
}
