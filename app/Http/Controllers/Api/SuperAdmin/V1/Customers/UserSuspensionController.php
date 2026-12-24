<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\Admin\CustomerUserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Admin\Customers\UserModeration;
use Illuminate\Http\JsonResponse;

/** Suspend a user and sign them out everywhere. */
final readonly class UserSuspensionController
{
    public function __construct(private UserModeration $users) {}

    /** Do it. */
    public function store(ReasonRequest $request, User $user): JsonResponse
    {
        return ApiResponse::success(CustomerUserResource::make($this->users->suspend($request->admin(), $user, $request->reason()))->resolve($request), 'User suspended and signed out everywhere.');
    }
}
