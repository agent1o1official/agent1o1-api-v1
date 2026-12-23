<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\RemoveAvatar;
use App\Actions\Auth\ReplaceAvatar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UploadAvatarRequest;
use App\Http\Resources\Auth\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

/** Upload or remove the member's picture. */
final class AvatarController extends Controller
{
    /** Upload it, replacing the one before. */
    public function store(UploadAvatarRequest $request, #[CurrentUser] User $user, ReplaceAvatar $replace): JsonResponse
    {
        $picture = $request->file('avatar');

        if (! $picture instanceof UploadedFile || ! $replace->handle($user, $picture, $picture->extension() ?? '')) {
            return ApiResponse::error('The picture could not be saved. Please try again.', 502);
        }

        return ApiResponse::success(['user' => UserResource::make($user)], 'Picture updated.');
    }

    /** Remove it. */
    public function destroy(#[CurrentUser] User $user, RemoveAvatar $remove): JsonResponse
    {
        $remove->handle($user);

        return ApiResponse::success(['user' => UserResource::make($user)], 'Picture removed.');
    }
}
