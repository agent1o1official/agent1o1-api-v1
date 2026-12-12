<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\ConfirmTwoFactor;
use App\Actions\Auth\DisableTwoFactor;
use App\Actions\Auth\EnableTwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CurrentPasswordRequest;
use App\Http\Requests\Auth\TwoFactorCodeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Turn two-factor authentication on and off. */
final class TwoFactorController extends Controller
{
    /** Start turning it on: give the authenticator app its secret. */
    public function store(CurrentPasswordRequest $request, #[CurrentUser] User $user, EnableTwoFactor $enableTwoFactor): JsonResponse
    {
        $setup = $enableTwoFactor->handle($user);

        return ApiResponse::success(
            ['secret' => $setup->secret, 'otpauth_url' => $setup->otpauthUrl],
            'Scan the QR code with your authenticator app, then confirm with a code to finish enabling two-factor authentication.',
        );
    }

    /** Finish turning it on with a code from the app. */
    public function update(TwoFactorCodeRequest $request, #[CurrentUser] User $user, ConfirmTwoFactor $confirmTwoFactor): JsonResponse
    {
        return ApiResponse::success(
            ['recovery_codes' => $confirmTwoFactor->handle($user, $request->string('code')->toString())],
            'Two-factor authentication enabled. Store these recovery codes somewhere safe: they will not be shown again.',
        );
    }

    /** Turn it off. */
    public function destroy(CurrentPasswordRequest $request, #[CurrentUser] User $user, DisableTwoFactor $disableTwoFactor): Response
    {
        $disableTwoFactor->handle($user);

        return ApiResponse::noContent();
    }
}
