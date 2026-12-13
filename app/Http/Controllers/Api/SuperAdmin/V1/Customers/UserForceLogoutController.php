<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Admin\Customers\UserModeration;
use Illuminate\Http\JsonResponse;

/** End every session of a user. */
final readonly class UserForceLogoutController
{
    public function __construct(private UserModeration $users) {}

    /** Do it. */
    public function store(ReasonRequest $request, User $user): JsonResponse
    {
        $this->users->forceLogout($request->admin(), $user, $request->reason());

        return ApiResponse::success(null, 'All sessions of this user were ended.');
    }
}
