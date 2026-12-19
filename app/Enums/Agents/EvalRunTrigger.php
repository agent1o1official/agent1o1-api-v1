<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** Why an eval run started: by hand, or because a new version was published. */
enum EvalRunTrigger: string
{
    case Manual = 'manual';
    case Publish = 'publish';
}
