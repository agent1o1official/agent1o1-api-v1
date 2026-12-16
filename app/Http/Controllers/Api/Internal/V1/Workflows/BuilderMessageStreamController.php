<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\BuilderStreamRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Builder\BuilderStream;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Catch up on a builder reply's live events after the last one the app saw. */
final class BuilderMessageStreamController extends Controller
{
    /** Get the events after the given number; when truncated, the app reloads the message instead. */
    public function __invoke(BuilderStreamRequest $request, Workspace $workspace, WorkflowBuilderSession $session, WorkflowBuilderMessage $message, BuilderStream $stream): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id || $message->session_id !== $session->id, 404);

        return ApiResponse::success($stream->since($message->id, $request->afterSeq()));
    }
}
