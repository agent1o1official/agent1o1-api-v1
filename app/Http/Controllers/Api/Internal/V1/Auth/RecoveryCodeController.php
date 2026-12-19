<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\RegenerateRecoveryCodes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CurrentPasswordRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Manage two-factor recovery codes. */
final class RecoveryCodeController extends Controller
{
    /** Count the recovery codes left; they are stored hashed, so they can't be shown again. */
    public function index(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success(['recovery_codes_remaining' => count($user->two_factor_recovery_codes ?? [])]);
    }

    /** Replace the recovery codes. */
    public function store(CurrentPasswordRequest $request, #[CurrentUser] User $user, RegenerateRecoveryCodes $regenerateRecoveryCodes): JsonResponse
    {
        return ApiResponse::success(
            ['recovery_codes' => $regenerateRecoveryCodes->handle($user)],
            'Recovery codes regenerated. Store these somewhere safe: they will not be shown again.',
        );
    }
}
