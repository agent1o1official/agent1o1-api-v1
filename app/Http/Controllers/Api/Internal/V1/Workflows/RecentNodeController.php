<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Data\Integrations\NodeDescriptor;
use App\Enums\Workspaces\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List the step types the member used most recently, for the top of the step picker. */
final class RecentNodeController
{
    private const int LIMIT = 12;

    /** List them, newest first. */
    public function index(Workspace $workspace, #[CurrentUser] User $user, NodeRegistry $nodes): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);

        $types = NodeRun::query()->join('runs', 'runs.id', '=', 'node_runs.run_id')
            ->where('runs.workspace_id', $workspace->id)->where('runs.triggered_by', $user->id)->where('node_runs.created_at', '>=', now()->subDays(30))
            ->selectRaw('node_runs.type as type, max(node_runs.created_at) as last_used')->groupBy('node_runs.type')->orderByDesc('last_used')->limit(self::LIMIT * 2)->toBase()->get();
        $recent = [];

        foreach ($types as $row) {
            $descriptor = $nodes->descriptor(Cast::string($row->type ?? ''));

            if ($descriptor instanceof NodeDescriptor && count($recent) < self::LIMIT) {
                $recent[] = ['type' => $descriptor->type, 'name' => $descriptor->name, 'category' => $descriptor->category, 'last_used_at' => $row->last_used ?? null];
            }
        }

        return ApiResponse::success(['nodes' => $recent]);
    }
}
