<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Runtime\Memory;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Memory\MemoryStore;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, add, correct and forget what an agent has remembered across its conversations. */
final class AgentMemoryController extends Controller
{
    private const int LIMIT = 500;

    /** List them, newest first, matching a search when given. */
    public function index(Request $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $search = $request->string('search')->trim()->toString();

        $memories = Memory::query()->where('workspace_id', $workspace->id)->where('scope', $this->scope($agent))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $inner): Builder => $inner->whereLike('key', '%'.addcslashes($search, '\\%_').'%')->orWhereLike('value', '%'.addcslashes($search, '\\%_').'%')))
            ->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (Memory $memory): array => ['id' => $memory->id, 'key' => $memory->getAttribute('key'), 'value' => $memory->getAttribute('value'), 'type' => $memory->getAttribute('type'), 'updated_at' => $memory->updated_at]);

        return ApiResponse::success(['memories' => $memories]);
    }

    /** Teach it something about the member, as if it had remembered it. */
    public function store(Request $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $request->validate(['key' => ['required', 'string', 'max:'.MemoryStore::MAX_KEY_CHARS], 'value' => ['required', 'string', 'max:'.MemoryStore::MAX_VALUE_CHARS], 'type' => ['sometimes', 'string', 'max:32']]);

        $memory = Memory::query()->updateOrCreate(
            ['scope' => $this->scope($agent), 'user_id' => $user->id, 'key' => $request->string('key')->toString()],
            ['workspace_id' => $workspace->id, 'value' => $request->string('value')->toString(), 'type' => $request->string('type', 'fact')->toString()],
        );

        return ApiResponse::created(['memory' => ['id' => $memory->id, 'key' => $memory->getAttribute('key'), 'value' => $memory->getAttribute('value'), 'type' => $memory->getAttribute('type'), 'updated_at' => $memory->updated_at]], 'Saved.');
    }

    /** Correct one. */
    public function update(Request $request, Workspace $workspace, Agent $agent, Memory $memory): JsonResponse
    {
        $this->authorizeMemory($workspace, $agent, $memory);
        $request->validate(['value' => ['required', 'string', 'max:5000']]);
        $memory->update(['value' => $request->string('value')->toString()]);

        return ApiResponse::success(['memory' => ['id' => $memory->id, 'key' => $memory->getAttribute('key'), 'value' => $memory->getAttribute('value'), 'type' => $memory->getAttribute('type'), 'updated_at' => $memory->updated_at]]);
    }

    /** Forget one. */
    public function destroy(Workspace $workspace, Agent $agent, Memory $memory): Response
    {
        $this->authorizeMemory($workspace, $agent, $memory);
        $memory->delete();

        return ApiResponse::noContent();
    }

    /** Stop unless the member may manage the agent and the memory is the agent's. */
    private function authorizeMemory(Workspace $workspace, Agent $agent, Memory $memory): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id || $memory->getAttribute('workspace_id') !== $workspace->id || $memory->getAttribute('scope') !== $this->scope($agent), 404);
    }

    /** Get the memory scope an agent's conversations share. */
    private function scope(Agent $agent): string
    {
        return "agent:{$agent->id}";
    }
}
