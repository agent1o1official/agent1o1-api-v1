<?php

declare(strict_types=1);

namespace App\Enums\Agents;

use App\Enums\Integrations\ActionEffect;

/** How freely an agent acts: read only, ask before any change, or act alone except for what can't be undone. */
enum AgentAutonomy: string
{
    case ReadOnly = 'read_only';
    case Ask = 'ask';
    case Autopilot = 'autopilot';

    /** Get the least effect that waits for a person; read-only agents never get that far. */
    public function threshold(): ActionEffect
    {
        return match ($this) {
            self::ReadOnly, self::Ask => ActionEffect::Write,
            self::Autopilot => ActionEffect::Destructive,
        };
    }
}
