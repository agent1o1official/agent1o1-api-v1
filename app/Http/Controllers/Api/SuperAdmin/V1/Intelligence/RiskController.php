<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\Risks;
use Illuminate\Http\JsonResponse;

/** Show a list of customers worth a look. */
final readonly class RiskController
{
    public function __construct(private Risks $risks) {}

    /** Show one list. */
    public function show(string $list): JsonResponse
    {
        return ApiResponse::success($this->risks->list($list));
    }
}
