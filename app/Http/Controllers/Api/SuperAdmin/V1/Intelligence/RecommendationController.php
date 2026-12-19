<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\AdminRecommendation;
use App\Services\Admin\Intelligence\Recommendations;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List recommendations, work them out again, and decide one. */
final readonly class RecommendationController
{
    public function __construct(private Recommendations $recommendations) {}

    /** List them, open ones by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(AdminRecommendation::query()->where('status', $request->string('status', 'open')->toString())->latest('last_seen_at')->limit(200)->get()->toArray());
    }

    /** Work them out again now. */
    public function store(): JsonResponse
    {
        return ApiResponse::success(['open' => $this->recommendations->refresh()]);
    }

    /** Dismiss one, or mark it done. */
    public function update(AdminRequest $request, AdminRecommendation $recommendation): JsonResponse
    {
        $request->validate(['status' => ['required', Rule::in(['dismissed', 'done'])]]);

        return ApiResponse::success($this->recommendations->decide($request->admin(), $recommendation, $request->string('status')->toString())->toArray());
    }
}
