<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Models\Auth\User;
use App\Models\Integrations\NodeCategory;

/** Pin an app for a member, or unpin it. */
final readonly class SetAppPin
{
    /** Set the pin. */
    public function handle(NodeCategory $app, User $user, bool $pinned): void
    {
        if ($pinned) {
            $app->pinnedByUsers()->syncWithoutDetaching([$user->id]);
        } else {
            $app->pinnedByUsers()->detach($user->id);
        }
    }
}
