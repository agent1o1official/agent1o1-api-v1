<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Accounts;

use App\Http\Resources\Admin\SuperAdminLoginEventResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdmin;
use Illuminate\Http\JsonResponse;

/** Show a super admin's sign-in history. */
final readonly class SuperAdminLoginEventController
{
    /** List the latest hundred. */
    public function index(SuperAdmin $account): JsonResponse
    {
        return ApiResponse::success(['events' => SuperAdminLoginEventResource::collection($account->loginEvents()->latest('created_at')->limit(100)->get())]);
    }
}
