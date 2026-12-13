<?php

declare(strict_types=1);

namespace App\Enums\Artifacts;

/** Where an artifact came from: made by Orb, an agent or a run, or uploaded by a member. */
enum ArtifactOrigin: string
{
    case Made = 'made';
    case Uploaded = 'uploaded';
}
