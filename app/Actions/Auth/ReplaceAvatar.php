<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Auth\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SplFileInfo;

/** Give a member a new profile picture, deleting the one before. */
final readonly class ReplaceAvatar
{
    public const string DIRECTORY = 'avatars';

    /** Store it; false when the storage refused it, which leaves the old one in place. */
    public function handle(User $user, SplFileInfo $picture, string $extension): bool
    {
        $path = Storage::putFileAs(self::DIRECTORY, $picture->getRealPath() ?: $picture->getPathname(), Str::uuid7().'.'.$extension);

        if ($path === false) {
            return false;
        }

        $previous = $user->avatarPath();
        $user->forceFill(['avatar_path' => $path])->save();

        if (is_string($previous)) {
            Storage::delete($previous);
        }

        return true;
    }
}
