<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\JsonResponse;

/** Replace the signed-in super admin's recovery codes. */
final readonly class RecoveryCodeController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** Replace them. */
    public function store(StepUpRequest $request): JsonResponse
    {
        return ApiResponse::success(['recovery_codes' => $this->signIn->regenerateRecoveryCodes($request->admin())], 'New recovery codes generated. The old ones no longer work.');
    }
}
