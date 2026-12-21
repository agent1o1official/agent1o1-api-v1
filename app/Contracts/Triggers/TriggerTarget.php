<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;

/**
 * A kind of thing a trigger can start, such as a workflow or an agent.
 *
 * Triggers sit below the engines, so each engine registers its kind with
 * TriggerTargets; the trigger pipeline only ever talks to this.
 */
interface TriggerTarget
{
    /** Get the morph alias triggers store as their target type. */
    public function type(): string;

    /** Determine whether the workspace has a target with this id. */
    public function exists(Workspace $workspace, string $id): bool;

    /** Get the target's name, for messages. */
    public function name(Trigger $trigger): ?string;

    /** Determine whether the target can run right now. */
    public function canRun(Trigger $trigger): bool;

    /** Determine whether the target has a run that hasn't finished. */
    public function isAlreadyRunning(Trigger $trigger): bool;

    /** Count the target's runs executing now, leaving out ones parked on a person or a callback. */
    public function activeRuns(Trigger $trigger): int;

    /**
     * Start the target with an event's payload and get the new run's id.
     *
     * The event's id lets a target remember which run an event started, so firing it again after an interruption finds that run.
     *
     * @param  array<string, mixed>  $payload
     */
    public function start(Trigger $trigger, array $payload, ?string $eventId = null): string;

    /**
     * Get the validation rules for the config keys only this kind of target has.
     *
     * @return array<string, mixed>
     */
    public function configRules(): array;
}
