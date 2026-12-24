<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\SuperAdminLoginRequest;
use App\Http\Responses\Admin\SignedInResponse;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\JsonResponse;

/** Check a super admin's password: the answer is a two-factor challenge, or a setup token when two-factor isn't set up yet. */
final readonly class LoginController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** Sign in. */
    public function store(SuperAdminLoginRequest $request): JsonResponse
    {
        $result = $this->signIn->login($request->string('email')->toString(), $request->string('password')->toString(), $request->ip());

        if ($result['stage'] === 'two_factor_challenge') {
            return ApiResponse::success(['two_factor_challenge' => $result['challenge_token']], 'Two-factor authentication code required.');
        }

        return SignedInResponse::make($result, 'Set up two-factor authentication to continue.', ['setup_required' => true]);
    }
}
