<?php

declare(strict_types=1);

namespace App\Contracts\Triggers;

use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;

/** A watched source whose shared watch covers what its triggers ask for, so it goes stale when a trigger needing more joins. */
interface RefreshesWatchForTrigger
{
    /** Determine whether the watch no longer covers the trigger and must be registered again. */
    public function watchIsStale(ProviderWatch $watch, Trigger $trigger): bool;
}
