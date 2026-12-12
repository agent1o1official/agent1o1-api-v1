<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\SendVerificationEmail;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Send email verification links. */
final class VerificationEmailController extends Controller
{
    /** Send the signed-in user a new verification link. */
    public function store(#[CurrentUser] User $user, SendVerificationEmail $sendVerificationEmail): JsonResponse
    {
        $sendVerificationEmail->handle($user);

        return ApiResponse::success(message: 'Verification email sent.');
    }
}
