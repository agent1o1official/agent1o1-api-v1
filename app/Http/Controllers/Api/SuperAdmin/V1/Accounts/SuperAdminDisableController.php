<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Accounts;

use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Resources\Admin\SuperAdminResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use Illuminate\Http\JsonResponse;

/** Switch a super admin off and end their sessions. */
final readonly class SuperAdminDisableController
{
    public function __construct(private SuperAdminAccounts $accounts) {}

    /** Do it. */
    public function store(StepUpRequest $request, SuperAdmin $account): JsonResponse
    {
        return ApiResponse::success(SuperAdminResource::make($this->accounts->disable($request->admin(), $account, $request->reason()))->resolve(), 'Account disabled.');
    }
}
