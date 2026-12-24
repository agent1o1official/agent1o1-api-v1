<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Catalog\CatalogHealth;
use Illuminate\Http\JsonResponse;

/** Show what is wrong or stale in the catalogue. */
final readonly class CatalogHealthController
{
    public function __construct(private CatalogHealth $health) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->health->report());
    }
}
