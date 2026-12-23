<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Auth\User;
use Illuminate\Support\Facades\Storage;

/** Remove a member's profile picture. */
final readonly class RemoveAvatar
{
    /** Remove it, if there is one. */
    public function handle(User $user): void
    {
        $previous = $user->avatarPath();

        if (is_string($previous)) {
            Storage::delete($previous);
            $user->forceFill(['avatar_path' => null])->save();
        }
    }
}
