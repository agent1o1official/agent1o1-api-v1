<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Auth\User;
use App\Models\Workflows\Workflow;

/** Star a workflow for a member, or take the star off. */
final readonly class SetWorkflowFavorite
{
    /** Set the star. */
    public function handle(Workflow $workflow, User $user, bool $favorite): void
    {
        if ($favorite) {
            $workflow->favoritedByUsers()->syncWithoutDetaching([$user->id]);
        } else {
            $workflow->favoritedByUsers()->detach($user->id);
        }
    }
}
