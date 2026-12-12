<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Resources\Ai\ModelCatalogResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;

/** Show the models people can pick. */
final class ModelCatalogController extends Controller
{
    /** List the active, public models in catalogue order. */
    public function index(): JsonResponse
    {
        $catalog = ModelCatalog::query()
            ->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true), 'minPlan'])
            ->where('is_active', true)
            ->where('is_internal', false)
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get();

        return ApiResponse::success(['model_catalog' => ModelCatalogResource::collection($catalog)]);
    }
}
