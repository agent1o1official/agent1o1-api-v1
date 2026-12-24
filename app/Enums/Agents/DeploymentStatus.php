<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** Whether a deployed agent answers its channel, or is paused and stays silent. */
enum DeploymentStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
}
