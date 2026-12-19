<?php

declare(strict_types=1);

namespace App\Enums\Artifacts;

/** Who in the workspace can open an artifact beyond its creator and the people it is shared with. */
enum ArtifactAccess: string
{
    case Restricted = 'restricted';
    case Workspace = 'workspace';
}
