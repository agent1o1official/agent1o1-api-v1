<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use App\Models\Triggers\Trigger;

/** A push source whose events carry the item that starts the trigger, with the same id the poll gives it so it never runs twice. */
interface ItemPushSource extends PushTriggerSource
{
    /**
     * Determine whether the item should start the trigger.
     *
     * @param  array<string, mixed>  $item
     */
    public function accepts(Trigger $trigger, array $item): bool;

    /**
     * Get the item an event carries, shaped like the poll's item for the same thing.
     *
     * @param  array<string, mixed>  $event
     *
     * @return array<string, mixed>
     */
    public function itemFor(array $event): array;

    /**
     * Get the item's stable id.
     *
     * @param  array<string, mixed>  $item
     */
    public function itemId(array $item): string;
}
