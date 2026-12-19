<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\ConnectorResource;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\Connector;
use Illuminate\Http\JsonResponse;

/** Show the app catalogue. */
final class ConnectorController extends Controller
{
    /** List the active apps, featured first. */
    public function index(): JsonResponse
    {
        $connectors = Connector::query()->where('is_active', true)->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('name')->get();

        return ApiResponse::success(['connectors' => ConnectorResource::collection($connectors)]);
    }

    /** Show one app. */
    public function show(Connector $connector): JsonResponse
    {
        return ApiResponse::success(['connector' => ConnectorResource::make($connector)]);
    }
}
