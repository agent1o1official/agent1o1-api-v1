<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Accounts;

use App\Http\Requests\Admin\ChangeSuperAdminRoleRequest;
use App\Http\Resources\Admin\SuperAdminResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use Illuminate\Http\JsonResponse;

/** Change a super admin's role. */
final readonly class SuperAdminRoleController
{
    public function __construct(private SuperAdminAccounts $accounts) {}

    /** Do it. */
    public function store(ChangeSuperAdminRoleRequest $request, SuperAdmin $account): JsonResponse
    {
        return ApiResponse::success(SuperAdminResource::make($this->accounts->changeRole($request->admin(), $account, $request->role(), $request->reason()))->resolve(), 'Role updated.');
    }
}
