<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use App\Models\Auth\User;

/** Stop sharing a file with a member. */
final readonly class UnshareArtifact
{
    /** Stop sharing it. */
    public function handle(Artifact $artifact, User $member): void
    {
        ArtifactShare::query()->where('group_id', $artifact->group_id)->where('user_id', $member->id)->delete();
    }
}
