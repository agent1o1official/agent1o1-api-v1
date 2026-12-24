<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\ChangePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

/** Change passwords. */
final class ChangePasswordController extends Controller
{
    /** Change the signed-in user's password. */
    public function store(ChangePasswordRequest $request, #[CurrentUser] User $user, ChangePassword $changePassword): Response
    {
        $changePassword->handle(
            $user,
            $request->string('current_password')->toString(),
            $request->string('password')->toString(),
            $request->boolean('revoke_other_sessions'),
        );

        return ApiResponse::noContent();
    }
}
