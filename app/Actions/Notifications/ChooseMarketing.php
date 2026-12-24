<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;

/** Switch marketing messages off or back on for someone, on every channel at once. */
final readonly class ChooseMarketing
{
    /** Save the choice; the first opt-out time is kept. */
    public function handle(User $user, bool $wanted): User
    {
        if ($wanted === ($user->marketing_opted_out_at === null)) {
            return $user;
        }

        $user->forceFill(['marketing_opted_out_at' => $wanted ? null : now()])->save();

        return $user;
    }
}
