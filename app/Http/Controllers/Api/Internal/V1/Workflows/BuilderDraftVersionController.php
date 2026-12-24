<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\RestoreBuilderVersionRequest;
use App\Http\Resources\Workflows\BuilderDraftVersionResource;
use App\Http\Resources\Workflows\BuilderSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderDraftVersion;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Builder\DraftEditor;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** List a builder draft's undo history and restore a snapshot. */
final class BuilderDraftVersionController extends Controller
{
    /** List the snapshots, newest first. */
    public function index(Request $request, Workspace $workspace, WorkflowBuilderSession $session): JsonResponse
    {
        $this->authorizeSession($workspace, $session);

        $versions = $session->draftVersions()
            ->select(['id', 'session_id', 'triggered_by', 'label', 'created_at'])
            ->with('triggeredBy:id,name')
            ->latest()
            ->latest('id')
            ->cursorPaginate(min(100, max(1, $request->integer('per_page', 50))))
            ->withQueryString();

        return ApiResponse::cursorPaginated(BuilderDraftVersionResource::collection($versions));
    }

    /** Restore a snapshot as the draft, refused when the draft moved on since the member loaded it. */
    public function store(RestoreBuilderVersionRequest $request, Workspace $workspace, WorkflowBuilderSession $session, WorkflowBuilderDraftVersion $version, #[CurrentUser] User $user, DraftEditor $editor): JsonResponse
    {
        $this->authorizeSession($workspace, $session);
        abort_if($version->session_id !== $session->id, 404);
        $session->assertEditable();

        $editor->restore($session, $version, $user, $request->filled('draft_lock_version') ? $request->integer('draft_lock_version') : null);

        return ApiResponse::success(['session' => BuilderSessionResource::make($session)], 'Draft restored.');
    }

    /** Check the member may use the builder and the session is the workspace's. */
    private function authorizeSession(Workspace $workspace, WorkflowBuilderSession $session): void
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id, 404);
    }
}
