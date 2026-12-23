<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\ConnectorResource;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\Connector;
use App\Models\Integrations\NodeCategory;
use App\Services\Integrations\Registry\NodeCatalog;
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

    /** Show one app with the triggers and actions it offers, and any problem an admin reported with it. */
    public function show(Connector $connector, NodeCatalog $catalog): JsonResponse
    {
        $category = NodeCategory::query()->firstWhere('slug', $connector->key);

        return ApiResponse::success([
            'connector' => ConnectorResource::make($connector),
            ...$catalog->offeredBy($connector->key),
            'status' => $category->status ?? 'operational',
            'status_note' => $category?->status_note,
        ]);
    }
}
