<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\SyncBuilderDraftRequest;
use App\Http\Resources\Workflows\BuilderSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Builder\DraftEditor;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/** Save the canvas's copy of a builder draft. */
final class BuilderDraftController extends Controller
{
    /** Replace the draft, refused when the canvas is behind. */
    public function update(SyncBuilderDraftRequest $request, Workspace $workspace, WorkflowBuilderSession $session, #[CurrentUser] User $user, DraftEditor $editor): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id, 404);
        $session->assertEditable();

        /** @var array{nodes: list<array{key: string, type: string, config?: ?array<string, mixed>, position?: ?array<string, mixed>}>, edges: list<array{from: string, to: string, condition?: ?string}>} $graph */
        $graph = ['nodes' => array_values($request->array('nodes')), 'edges' => array_values($request->array('edges'))];

        try {
            $editor->replace($session, $graph, $request->integer('draft_lock_version'), $user);
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422, ['graph' => [$exception->getMessage()]]);
        }

        return ApiResponse::success(['session' => BuilderSessionResource::make($session)], 'Draft saved.');
    }
}
