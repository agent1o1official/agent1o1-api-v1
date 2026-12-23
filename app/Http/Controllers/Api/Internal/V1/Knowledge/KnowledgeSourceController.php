<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Actions\Knowledge\CreateKnowledgeSource;
use App\Actions\Knowledge\DeleteKnowledgeSource;
use App\Actions\Knowledge\UpdateKnowledgeSource;
use App\Enums\Knowledge\KnowledgeSourceType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Api\Internal\V1\Knowledge\Concerns\AuthorizesKnowledgeSources;
use App\Http\Controllers\Controller;
use App\Http\Resources\Knowledge\KnowledgeSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** List, add, change and remove the web pages and apps the knowledge base keeps in sync. */
final class KnowledgeSourceController extends Controller
{
    use AuthorizesKnowledgeSources;

    /** List the shared sources and the member's own. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $sources = KnowledgeSource::query()
            ->with('credential:id,name')
            ->where('workspace_id', $workspace->id)
            ->where(fn (Builder $query): Builder => $query->whereNull('owner_id')->orWhere('owner_id', $user->id))
            ->latest()
            ->get();

        return ApiResponse::success(['sources' => KnowledgeSourceResource::collection($sources)]);
    }

    /** Add a source and start syncing it; a shared one needs agent.manage. */
    public function store(Request $request, Workspace $workspace, #[CurrentUser] User $user, CreateKnowledgeSource $create): JsonResponse
    {
        $private = $request->boolean('private');
        Gate::authorize('perform', [$workspace, $private ? Permission::AgentView : Permission::AgentManage]);

        $type = $request->validate(['type' => ['required', Rule::enum(KnowledgeSourceType::class)]], ['type.*' => 'Choose a web page or a connected app.'])['type'];
        /** @var array<string, mixed> $data */
        $data = $request->only(['name', 'collection', 'credential_id', 'config']);
        $source = $create->handle($workspace, $user, KnowledgeSourceType::from(is_string($type) ? $type : ''), $data, $private);

        return ApiResponse::created(['source' => KnowledgeSourceResource::make($source)], 'Source added. Syncing now.');
    }

    /** Rename a source, or change what it reads or through which account. */
    public function update(Request $request, Workspace $workspace, KnowledgeSource $knowledgeSource, #[CurrentUser] User $user, UpdateKnowledgeSource $update): JsonResponse
    {
        $this->authorizeChange($workspace, $knowledgeSource, $user);

        /** @var array<string, mixed> $data */
        $data = $request->only(['name', 'config', 'credential_id']);

        return ApiResponse::success(['source' => KnowledgeSourceResource::make($update->handle($knowledgeSource, $data, $user))], 'Saved.');
    }

    /** Remove a source and its documents. */
    public function destroy(Workspace $workspace, KnowledgeSource $knowledgeSource, #[CurrentUser] User $user, DeleteKnowledgeSource $delete): Response
    {
        $this->authorizeChange($workspace, $knowledgeSource, $user);

        $delete->handle($knowledgeSource);

        return ApiResponse::noContent();
    }
}
