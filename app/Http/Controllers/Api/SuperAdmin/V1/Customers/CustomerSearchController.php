<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Customers\CustomerSearch;
use Illuminate\Http\JsonResponse;

/** Search users, workspaces and runs from one box. */
final readonly class CustomerSearchController
{
    public function __construct(private CustomerSearch $search) {}

    /** Search. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->search->search($request->admin(), $request->string('q')->toString()));
    }
}
