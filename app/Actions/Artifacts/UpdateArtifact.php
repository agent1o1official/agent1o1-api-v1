<?php

declare(strict_types=1);

namespace App\Actions\Artifacts;

use App\Models\Artifacts\Artifact;

/** Rename a file or change its access, on every version of it. */
final readonly class UpdateArtifact
{
    /**
     * Save the changes.
     *
     * @param  array{title?: string, access?: string}  $changes
     */
    public function handle(Artifact $artifact, array $changes): Artifact
    {
        Artifact::query()->where('group_id', $artifact->group_id)->update($changes);

        return $artifact->refresh();
    }
}
