<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Upload or remove the member's picture. */
final class AvatarController extends Controller
{
    public const string DIRECTORY = 'avatars';

    /** Upload it, replacing the one before. */
    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048', 'dimensions:max_width=4096,max_height=4096']]);
        $file = $request->file('avatar');
        $path = $file === null || is_array($file) ? false : $file->storeAs(self::DIRECTORY, Str::uuid7().'.'.$file->extension());

        if ($path === false) {
            return ApiResponse::error('The picture could not be saved. Please try again.', 502);
        }

        $previous = $user->avatarPath();
        $user->forceFill(['avatar_path' => $path])->save();

        if (is_string($previous)) {
            Storage::delete($previous);
        }

        return ApiResponse::success(['user' => UserResource::make($user)], 'Picture updated.');
    }

    /** Remove it. */
    public function destroy(#[CurrentUser] User $user): JsonResponse
    {
        $previous = $user->avatarPath();

        if (is_string($previous)) {
            Storage::delete($previous);
            $user->forceFill(['avatar_path' => null])->save();
        }

        return ApiResponse::success(['user' => UserResource::make($user)], 'Picture removed.');
    }
}
