<?php

declare(strict_types=1);

namespace App\Actions\Triggers;

use App\Exceptions\Triggers\TriggerBelongsToWorkflow;
use App\Models\Triggers\Trigger;

/** Delete a trigger, unless a workflow's node owns it. */
final readonly class DeleteTrigger
{
    /**
     * Delete it.
     *
     * @throws TriggerBelongsToWorkflow
     */
    public function handle(Trigger $trigger): void
    {
        throw_if($trigger->trigger_node_key !== null, TriggerBelongsToWorkflow::class);

        $trigger->delete();
    }
}
