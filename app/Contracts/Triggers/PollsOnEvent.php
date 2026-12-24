<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use App\Models\Triggers\Trigger;

/** An item push source that, for some triggers, only uses an event as a sign to look now, since it carries too little. */
interface PollsOnEvent
{
    /**
     * Determine whether the event should make the trigger poll instead of being delivered as an item.
     *
     * @param  array<string, mixed>  $event
     */
    public function wantsPoll(Trigger $trigger, array $event): bool;
}
