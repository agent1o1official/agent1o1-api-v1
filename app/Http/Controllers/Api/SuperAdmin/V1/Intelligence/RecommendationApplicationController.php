<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\AdminRecommendation;
use App\Services\Admin\Intelligence\Recommendations;
use Illuminate\Http\JsonResponse;

/** Apply a recommendation in one click. */
final readonly class RecommendationApplicationController
{
    public function __construct(private Recommendations $recommendations) {}

    /**
     * Do what the recommendation suggests, then mark it done.
     *
     * @throws AdminRefused
     */
    public function store(StepUpRequest $request, AdminRecommendation $recommendation): JsonResponse
    {
        return ApiResponse::success($this->recommendations->apply($request->admin(), $recommendation)->toArray());
    }
}
