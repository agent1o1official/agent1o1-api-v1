<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

use App\Data\Runtime\ModelSettings;
use App\Models\Runtime\Session;

/** A host that sets how its sessions' model runs. */
interface TunesModel
{
    /** Get the settings for a session's turns. */
    public function modelSettings(Session $session): ModelSettings;
}
