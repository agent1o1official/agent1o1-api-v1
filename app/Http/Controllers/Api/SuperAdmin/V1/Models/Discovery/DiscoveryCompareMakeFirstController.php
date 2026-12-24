<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\MakeRouteFirstRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Models\Discovery\ProviderModelComparison;
use Illuminate\Http\JsonResponse;

class DiscoveryCompareMakeFirstController
{
    public function __construct(private readonly ProviderModelComparison $comparison) {}

    public function store(MakeRouteFirstRequest $request): JsonResponse
    {
        $route = ModelRoute::query()->with('modelCatalog')->findOrFail($request->string('route_id')->toString());
        $catalog = $this->comparison->makeFirst($request->admin(), $route, $request->string('reason')->toString());

        return ApiResponse::success(['model_catalog_id' => $catalog->id, 'route_id' => $route->id], "{$route->execution_provider} is now tried first for {$catalog->slug}.");
    }
}
