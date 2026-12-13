<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\Admin\CustomerUserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Admin\Customers\UserModeration;
use Illuminate\Http\JsonResponse;

/** Restore a suspended user. */
final readonly class UserRestoreController
{
    public function __construct(private UserModeration $users) {}

    /** Do it. */
    public function store(ReasonRequest $request, User $user): JsonResponse
    {
        return ApiResponse::success(CustomerUserResource::make($this->users->unsuspend($request->admin(), $user, $request->reason()))->resolve($request), 'User restored.');
    }
}
