<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\SuperAdminResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Show the signed-in super admin. */
final readonly class MeController
{
    /** Show them. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(['admin' => SuperAdminResource::make($request->admin())->resolve(), 'token_scope' => $request->adminToken()->scope]);
    }
}
