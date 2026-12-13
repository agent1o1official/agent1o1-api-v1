<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\TokenRefreshRequest;
use App\Http\Responses\Admin\SignedInResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\JsonResponse;

/** Trade a refresh token for a fresh pair. */
final readonly class TokenRefreshController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** Refresh. */
    public function store(TokenRefreshRequest $request): JsonResponse
    {
        return SignedInResponse::make($this->signIn->refresh($request->string('refresh_token')->toString(), $request->ip()), 'Token refreshed.');
    }
}
