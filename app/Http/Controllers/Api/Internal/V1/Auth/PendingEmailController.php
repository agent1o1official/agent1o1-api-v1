<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\CancelEmailChange;
use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Manage a pending email change. */
final class PendingEmailController extends Controller
{
    /** Cancel the pending email change. */
    public function destroy(#[CurrentUser] User $user, CancelEmailChange $cancelEmailChange): JsonResponse
    {
        $cancelEmailChange->handle($user);

        return ApiResponse::success(['user' => UserResource::make($user)], 'Pending email change cancelled.');
    }
}
