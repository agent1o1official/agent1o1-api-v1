<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\ChangePasswordRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\JsonResponse;

/** Change the signed-in super admin's password. */
final readonly class PasswordController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** Change it. */
    public function store(ChangePasswordRequest $request): JsonResponse
    {
        $this->signIn->changePassword($request->admin(), $request->adminToken(), $request->string('current_password')->toString(), $request->string('password')->toString());

        return ApiResponse::success(null, 'Password changed. Your other sessions were signed out.');
    }
}
