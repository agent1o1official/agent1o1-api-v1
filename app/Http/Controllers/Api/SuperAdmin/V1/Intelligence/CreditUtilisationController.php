<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\EconomicsDetail;
use Illuminate\Http\JsonResponse;

/** Show how much of their monthly credits customers use. */
final readonly class CreditUtilisationController
{
    public function __construct(private EconomicsDetail $economics) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->economics->creditUtilisation());
    }
}
