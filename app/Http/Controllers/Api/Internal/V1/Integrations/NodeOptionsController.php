<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\LoadNodeOptionsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Options\NodeOptions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Load the choices of a node setting, such as Slack channels. */
final class NodeOptionsController extends Controller
{
    /** Load one page of choices. */
    public function __invoke(LoadNodeOptionsRequest $request, Workspace $workspace, #[CurrentUser] User $user, NodeOptions $options): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NodeView]);
        Gate::authorize('perform', [$workspace, Permission::ConnectorView]);

        $search = $request->string('search')->toString();
        $cursor = $request->string('cursor')->toString();

        return ApiResponse::success($options->load(
            $workspace,
            $user,
            $request->string('type')->toString(),
            $request->string('field')->toString(),
            $request->config(),
            $search === '' ? null : $search,
            $cursor === '' ? null : $cursor,
        )->toArray());
    }
}
