<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Auth\User;

/** Drop a pending email change. */
final readonly class CancelEmailChange
{
    /** Forget the pending email. */
    public function handle(User $user): void
    {
        $user->forceFill([
            'pending_email' => null,
            'pending_email_requested_at' => null,
        ])->save();
    }
}
