<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\DeleteAccount;
use App\Actions\Auth\UpdateProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\DeleteAccountRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\Auth\UserResource;
use App\Http\Responses\ApiResponse;
use App\Http\Responses\Auth\AuthResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Show and change the signed-in user's own account. */
final class ProfileController extends Controller
{
    /** Show the signed-in user. */
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success(['user' => UserResource::make($user)]);
    }

    /** Change the name, or ask to move to a new email. */
    public function update(UpdateProfileRequest $request, #[CurrentUser] User $user, UpdateProfile $updateProfile): JsonResponse
    {
        $email = $request->validated('email');
        $emailChangeRequested = is_string($email) && $email !== $user->email;

        $updateProfile->handle(
            $user,
            name: $request->has('name') ? $request->string('name')->toString() : null,
            email: is_string($email) ? $email : null,
            changesTimezone: $request->has('timezone'),
            timezone: $request->filled('timezone') ? $request->string('timezone')->toString() : null,
        );

        return ApiResponse::success(
            ['user' => UserResource::make($user->refresh())],
            $emailChangeRequested
                ? "Profile updated. Confirm the change from the link we sent to {$email}: until then your sign-in address stays the same."
                : 'User updated successfully.',
        );
    }

    /** Delete the signed-in user's account. */
    public function destroy(DeleteAccountRequest $request, #[CurrentUser] User $user, DeleteAccount $deleteAccount): Response
    {
        $deleteAccount->handle($user);

        return AuthResponse::signedOut();
    }
}
