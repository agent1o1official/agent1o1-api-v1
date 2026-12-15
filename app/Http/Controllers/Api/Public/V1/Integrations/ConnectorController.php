<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Integrations;

use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Integrations\PublicConnectorResource;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\Connector;
use Illuminate\Http\JsonResponse;

/** List the apps a public API caller can add accounts for. */
final class ConnectorController extends PublicController
{
    /** List the active ones by name. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(['connectors' => PublicConnectorResource::collection(Connector::query()->where('is_active', true)->orderBy('name')->get())]);
    }
}
