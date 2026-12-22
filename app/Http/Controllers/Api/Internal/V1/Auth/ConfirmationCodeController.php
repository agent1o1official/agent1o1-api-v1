<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\SendConfirmationCode;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Email confirmation codes to members without a password. */
final class ConfirmationCodeController extends Controller
{
    /** Send the signed-in user a new code. */
    public function store(#[CurrentUser] User $user, SendConfirmationCode $sendConfirmationCode): JsonResponse
    {
        $sendConfirmationCode->handle($user);

        return ApiResponse::success(message: 'We emailed you a confirmation code.');
    }
}
