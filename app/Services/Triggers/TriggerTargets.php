<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Contracts\Triggers\PrivateTarget;
use App\Contracts\Triggers\TriggerTarget;
use App\Exceptions\Triggers\TriggerTargetMissing;
use App\Models\Triggers\Trigger;
use Illuminate\Container\Attributes\Singleton;

/** Know the kinds of things triggers can start, and reach a trigger's own. */
#[Singleton]
final class TriggerTargets
{
    /** @var array<string, TriggerTarget> */
    private array $targets = [];

    /** Register a kind of target. */
    public function register(TriggerTarget $target): void
    {
        $this->targets[$target->type()] = $target;
    }

    /**
     * Get the target types the workspace's triggers can start, leaving out what belongs to one member.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys(array_filter($this->targets, fn (TriggerTarget $target): bool => ! $target instanceof PrivateTarget));
    }

    /** Find the kind of target for a type. */
    public function find(string $type): ?TriggerTarget
    {
        return $this->targets[$type] ?? null;
    }

    /** Determine whether the trigger's target can run right now. */
    public function canRun(Trigger $trigger): bool
    {
        return $this->find($trigger->target_type)?->canRun($trigger) ?? false;
    }

    /** Determine whether the trigger's target has a run that hasn't finished. */
    public function isAlreadyRunning(Trigger $trigger): bool
    {
        return $this->find($trigger->target_type)?->isAlreadyRunning($trigger) ?? false;
    }

    /** Count the trigger's target's runs executing now. */
    public function activeRuns(Trigger $trigger): int
    {
        return $this->find($trigger->target_type)?->activeRuns($trigger) ?? 0;
    }

    /** Get the trigger's target's name. */
    public function name(Trigger $trigger): ?string
    {
        return $this->find($trigger->target_type)?->name($trigger);
    }

    /**
     * Start the trigger's target and get the run's id.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws TriggerTargetMissing
     */
    public function start(Trigger $trigger, array $payload, ?string $eventId = null): string
    {
        $target = $this->find($trigger->target_type) ?? throw new TriggerTargetMissing($trigger->id);

        return $target->start($trigger, $payload, $eventId);
    }
}
