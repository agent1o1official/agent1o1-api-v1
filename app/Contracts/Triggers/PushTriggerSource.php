<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;

/**
 * A provider whose changes can start a trigger the moment they happen, instead of at its next poll.
 *
 * The trigger's poll stays as the fallback and catches anything push missed.
 * An item source's events carry the item; a watched source only says
 * something changed, and the trigger's own poll fetches what.
 */
interface PushTriggerSource
{
    /** Get the provider key its events are filed under. */
    public function provider(): string;

    /** Determine whether this provider's push is switched on and set up here. */
    public function isEnabled(): bool;

    /** Determine whether it can serve the trigger. */
    public function supports(Trigger $trigger): bool;

    /**
     * Get what provider events are matched on for the trigger, such as a team or mailbox, or null when it can't be known.
     *
     * @throws ConnectorFailed when the account needs reconnecting
     */
    public function routingKeyFor(Trigger $trigger, ?ProviderWatch $watch = null): ?string;

    /** Get what will stop events arriving even though the subscription exists, in words for the trigger's owner. */
    public function accessWarning(Trigger $trigger): ?string;
}
