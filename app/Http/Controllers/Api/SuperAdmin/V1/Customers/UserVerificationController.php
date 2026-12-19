<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Admin\Customers\UserModeration;
use Illuminate\Http\JsonResponse;

/** Send a user's verification email again. */
final readonly class UserVerificationController
{
    public function __construct(private UserModeration $users) {}

    /** Do it. */
    public function store(ReasonRequest $request, User $user): JsonResponse
    {
        $this->users->resendVerification($request->admin(), $user, $request->reason());

        return ApiResponse::success(null, 'Verification email sent.');
    }
}
