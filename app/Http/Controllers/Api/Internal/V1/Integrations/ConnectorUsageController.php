<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Contracts\Integrations\ReportsStepUse;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\StepUseResource;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\Connector;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show the workflows that use an app, whichever account their steps run on. */
final class ConnectorUsageController extends Controller
{
    /** List them, with how many of each one's steps run on the default account. */
    public function index(Workspace $workspace, Connector $connector, NodeCatalog $catalog, ReportsStepUse $steps): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorView]);

        return ApiResponse::success(['usage' => ['workflows' => StepUseResource::collection($steps->ofNodes($workspace, $catalog->typesOf($connector->key)))]]);
    }
}
