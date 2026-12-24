<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Exceptions\Triggers\WatchRefused;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use Illuminate\Http\Client\RequestException;

/** A push source that registers a watch with the provider, which then says when something changed, making the trigger poll at once. */
interface WatchedTriggerSource extends PushTriggerSource
{
    /** Get what the trigger watches, so triggers on the same thing share a watch, or null when it can't be watched. */
    public function watchKeyFor(Trigger $trigger): ?string;

    /**
     * Register the watch and fill in its external id, secret, meta, expiry and renewal time.
     *
     * @throws ConnectorFailed when the account can't be used
     * @throws WatchRefused when the provider refuses it in words
     * @throws RequestException when the provider answers with an error
     */
    public function createWatch(ProviderWatch $watch, Trigger $trigger): void;

    /**
     * Extend the watch before it expires, or replace it.
     *
     * @throws ConnectorFailed when the account can't be used
     * @throws WatchRefused when the provider refuses it in words
     * @throws RequestException when the provider answers with an error
     */
    public function renewWatch(ProviderWatch $watch): void;

    /** Remove the registration; one already gone is fine. */
    public function deleteWatch(ProviderWatch $watch): void;
}
