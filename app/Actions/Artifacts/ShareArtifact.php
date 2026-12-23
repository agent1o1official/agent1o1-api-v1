<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use App\Models\Auth\User;

/** Share a file, every version of it, with a member. */
final readonly class ShareArtifact
{
    /** Share it, keeping who first did. */
    public function handle(Artifact $artifact, User $member, User $grantedBy): ArtifactShare
    {
        return ArtifactShare::query()->firstOrCreate(['group_id' => $artifact->group_id, 'user_id' => $member->id], ['granted_by' => $grantedBy->id]);
    }
}
