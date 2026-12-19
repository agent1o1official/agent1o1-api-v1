<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\Builder\SendBuilderMessage;
use App\Enums\Workflows\BuilderMessageMode;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\StoreBuilderMessageRequest;
use App\Http\Resources\Workflows\BuilderMessageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Rules\Artifacts\MessageFiles;
use App\Services\Artifacts\StoreMessageFiles;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List, send and read builder messages; a reply is followed live on the session channel or by reading it. */
final class BuilderMessageController extends Controller
{
    /** List the session's messages, oldest first. */
    public function index(Workspace $workspace, WorkflowBuilderSession $session): JsonResponse
    {
        $this->authorizeSession($workspace, $session);

        return ApiResponse::success(['messages' => BuilderMessageResource::collection($session->messages()->with('modelCatalog')->oldest()->oldest('id')->get())]);
    }

    /** Send a message, getting the pending reply. */
    public function store(StoreBuilderMessageRequest $request, Workspace $workspace, WorkflowBuilderSession $session, #[CurrentUser] User $user, SendBuilderMessage $send, StoreMessageFiles $storeFiles): JsonResponse
    {
        $this->authorizeSession($workspace, $session);

        /** @var ?array{nodes?: list<string>, credentials?: list<string>} $context */
        $context = $request->filled('context') ? $request->array('context') : null;

        $files = $storeFiles->handle($workspace, $user, MessageFiles::uploaded($request));

        $reply = $send->handle(
            $session,
            $user,
            $request->string('message')->toString(),
            $request->enum('mode', BuilderMessageMode::class) ?? BuilderMessageMode::Build,
            $context,
            $request->filled('model_catalog_id') ? $request->string('model_catalog_id')->toString() : null,
            [...Cast::strings($request->input('attachments') ?? []), ...$files],
        );

        return ApiResponse::created(['message' => BuilderMessageResource::make($reply)], 'Message sent.');
    }

    /** Read one message, as a reply is polled while it is written. */
    public function show(Workspace $workspace, WorkflowBuilderSession $session, WorkflowBuilderMessage $message): JsonResponse
    {
        $this->authorizeSession($workspace, $session);
        abort_if($message->session_id !== $session->id, 404);

        return ApiResponse::success(['message' => BuilderMessageResource::make($message->load('modelCatalog'))]);
    }

    /** Check the member may use the builder and the session is the workspace's. */
    private function authorizeSession(Workspace $workspace, WorkflowBuilderSession $session): void
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id, 404);
    }
}
