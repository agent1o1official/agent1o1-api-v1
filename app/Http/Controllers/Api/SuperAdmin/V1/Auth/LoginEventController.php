<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\SuperAdminLoginEventResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Show the signed-in super admin's sign-in history. */
final readonly class LoginEventController
{
    /** List the latest hundred. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(['events' => SuperAdminLoginEventResource::collection($request->admin()->loginEvents()->latest('created_at')->limit(100)->get())]);
    }
}
