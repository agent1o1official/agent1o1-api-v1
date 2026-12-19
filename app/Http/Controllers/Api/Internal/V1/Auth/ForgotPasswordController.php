<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\SendPasswordResetLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Send password reset links. */
final class ForgotPasswordController extends Controller
{
    /** Email a reset link, answering the same whether the account exists or not. */
    public function store(ForgotPasswordRequest $request, SendPasswordResetLink $sendPasswordResetLink): JsonResponse
    {
        $sendPasswordResetLink->handle($request->string('email')->toString());

        return ApiResponse::success(message: 'If that email exists, a reset link has been sent.');
    }
}
