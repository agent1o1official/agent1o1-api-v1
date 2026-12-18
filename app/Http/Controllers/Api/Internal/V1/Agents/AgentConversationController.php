<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Actions\Agents\StartAgentConversation;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\ConversationSource;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\StartAgentConversationRequest;
use App\Http\Resources\Agents\AgentConversationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Artifacts\CollectMessageFiles;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Conversations with an agent: a member's own chats and tests, and every conversation for those who manage agents. */
final class AgentConversationController extends Controller
{
    private const int PER_PAGE = 50;

    /** List them, latest first, optionally by how they started; archived ones only when asked for. */
    public function index(Request $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentChat]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $manages = $workspace->roleOf($user)?->has(Permission::AgentManage) ?? false;

        $conversations = AgentConversation::query()
            ->where('agent_id', $agent->id)
            ->unless($manages, fn (Builder $query): Builder => $query->where('user_id', $user->id))
            ->when($request->filled('source'), fn (Builder $query): Builder => $query->where('source', $request->string('source')->toString()))
            ->when($request->boolean('archived'), fn (Builder $query): Builder => $query->whereNotNull('archived_at'), fn (Builder $query): Builder => $query->whereNull('archived_at'))
            ->with('version')
            ->latest('last_message_at')
            ->latest()
            ->cursorPaginate(self::PER_PAGE);

        return ApiResponse::cursorPaginated(AgentConversationResource::collection($conversations));
    }

    /** Start one on the published version, or on the draft as a test, optionally with its first message. */
    public function store(StartAgentConversationRequest $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user, StartAgentConversation $start, SendAgentMessage $send, CollectMessageFiles $collect): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentChat]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $request->validate(['autonomy' => $this->autonomyRules($workspace, $agent, $user)]);
        $files = $collect->handle($request, $workspace, $user);
        $draft = $request->boolean('draft');

        if ($draft) {
            Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        }

        $conversation = $start->handle($agent, $user, ConversationSource::Test, onDraft: $draft);

        if ($request->filled('autonomy')) {
            $conversation->update(['autonomy' => $request->string('autonomy')->toString()]);
        }

        if ($request->filled('text') || $files !== []) {
            $send->handle($conversation, $request->string('text')->toString(), attachments: $files);
        }

        return ApiResponse::created(['conversation' => AgentConversationResource::make($conversation->load('version'))], 'Conversation started.');
    }

    /** Read one. */
    public function show(Workspace $workspace, Agent $agent, AgentConversation $conversation, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeConversation($workspace, $agent, $conversation, $user);

        return ApiResponse::success(['conversation' => AgentConversationResource::make($conversation->load('version'))]);
    }

    /** Rename one, change how freely the agent acts in it, only simulate what it does, or archive it. */
    public function update(Request $request, Workspace $workspace, Agent $agent, AgentConversation $conversation, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeConversation($workspace, $agent, $conversation, $user);
        $request->validate(['title' => ['sometimes', 'required', 'string', 'max:255'], 'autonomy' => $this->autonomyRules($workspace, $agent, $user), 'test_mode' => ['sometimes', 'boolean:strict'], 'archived' => ['sometimes', 'boolean:strict']]);

        $conversation->update([
            ...Cast::array($request->only(['title', 'autonomy', 'test_mode'])),
            ...$request->has('archived') ? ['archived_at' => $request->boolean('archived') ? ($conversation->archived_at ?? now()) : null] : [],
        ]);

        return ApiResponse::success(['conversation' => AgentConversationResource::make($conversation->load('version'))], 'Saved.');
    }

    /** Delete one with its messages. */
    public function destroy(Workspace $workspace, Agent $agent, AgentConversation $conversation, #[CurrentUser] User $user): Response
    {
        $this->authorizeConversation($workspace, $agent, $conversation, $user);

        $conversation->runtimeSession?->delete();
        $conversation->delete();

        return ApiResponse::noContent();
    }

    /**
     * Get the rules for a conversation's own mode: any for those who manage agents, else none freer than the agent's.
     *
     * @return list<mixed>
     */
    private function autonomyRules(Workspace $workspace, Agent $agent, User $user): array
    {
        $manages = $workspace->roleOf($user)?->has(Permission::AgentManage) ?? false;
        $agentMode = AgentAutonomy::tryFrom(Cast::string($agent->currentVersion->snapshot['autonomy'] ?? '')) ?? $agent->autonomy;
        $allowed = array_values(array_filter(AgentAutonomy::cases(), fn (AgentAutonomy $mode): bool => $manages || $mode->rank() <= $agentMode->rank()));

        return ['sometimes', 'nullable', Rule::enum(AgentAutonomy::class)->only($allowed)];
    }

    /** Check the member may see the conversation. */
    private function authorizeConversation(Workspace $workspace, Agent $agent, AgentConversation $conversation, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentChat]);
        abort_if($agent->workspace_id !== $workspace->id || $conversation->agent_id !== $agent->id, 404);
        abort_unless($conversation->user_id === $user->id || ($workspace->roleOf($user)?->has(Permission::AgentManage) ?? false), 404);
    }
}
