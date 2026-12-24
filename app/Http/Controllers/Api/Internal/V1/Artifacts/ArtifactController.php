<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Artifacts;

use App\Actions\Artifacts\DeleteArtifact;
use App\Actions\Artifacts\StoreArtifact;
use App\Actions\Artifacts\UpdateArtifact;
use App\Contracts\Artifacts\FindsFileChats;
use App\Enums\Artifacts\ArtifactKind;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Artifacts\UpdateArtifactRequest;
use App\Http\Requests\Artifacts\UploadArtifactRequest;
use App\Http\Resources\Artifacts\ArtifactResource;
use App\Http\Responses\ApiResponse;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** List the work a member can open, upload files, show one with its versions, rename it, change its access, and delete it. */
final class ArtifactController extends Controller
{
    /** List the newest version of each piece of work, filtered by kind, origin, what it belongs to, the agent it came from, or a search. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user, FindsFileChats $chats): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ArtifactView]);
        $request->validate(['kind' => ['nullable', Rule::enum(ArtifactKind::class)], 'origin' => ['nullable', Rule::enum(ArtifactOrigin::class)], 'subject_type' => ['nullable', 'string'], 'subject_id' => ['nullable', 'required_with:subject_type', 'uuid'], 'agent_id' => ['nullable', 'uuid'], 'search' => ['nullable', 'string', 'max:255']]);

        $artifacts = Artifact::query()
            ->latestVersions()
            ->where('artifacts.workspace_id', $workspace->id)
            ->accessibleBy($user, $this->canManage($workspace))
            ->when($request->filled('kind'), fn (Builder $query): Builder => $query->where('artifacts.kind', $request->string('kind')->toString()))
            ->when($request->filled('origin'), fn (Builder $query): Builder => $query->where('artifacts.origin', $request->string('origin')->toString()))
            ->when($request->filled('subject_type'), fn (Builder $query): Builder => $query->where('artifacts.subject_type', $request->string('subject_type')->toString())->where('artifacts.subject_id', $request->string('subject_id')->toString()))
            ->when($request->filled('agent_id'), fn (Builder $query): Builder => $query->whereIn('artifacts.session_id', $chats->sessionsOf($workspace, $request->string('agent_id')->toString())))
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $term = '%'.addcslashes($request->string('search')->toString(), '\\%_').'%';

                $query->where(fn (Builder $match): Builder => $match->whereLike('artifacts.title', $term)->orWhereLike('artifacts.filename', $term));
            })
            ->latest('artifacts.created_at')
            ->latest('artifacts.id')
            ->cursorPaginate(min(100, max(1, $request->integer('per_page', 25))))
            ->withQueryString();

        $sources = $chats->find($workspace, $user, array_values(array_unique(array_filter(array_map(fn (Artifact $artifact): ?string => $artifact->session_id, $artifacts->items())))));
        $resources = ArtifactResource::collection($artifacts);

        foreach ($resources as $resource) {
            if ($resource instanceof ArtifactResource) {
                $resource->withChat($sources[$resource->session_id ?? ''] ?? null);
            }
        }

        return ApiResponse::cursorPaginated($resources);
    }

    /** Upload a file, as new work or the next version of work the member can open. */
    public function store(UploadArtifactRequest $request, Workspace $workspace, #[CurrentUser] User $user, StoreArtifact $store): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ArtifactManage]);

        $groupId = $request->filled('group_id') ? $request->string('group_id')->toString() : null;

        if ($groupId !== null) {
            $previous = Artifact::query()->where('workspace_id', $workspace->id)->where('group_id', $groupId)->first();
            abort_if(! $previous instanceof Artifact || ! $previous->isAccessibleBy($user, $this->canManage($workspace)), 404);
        }

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $artifact = $store->handle(
            $workspace,
            $file->getClientOriginalName(),
            $file->getMimeType() ?? 'application/octet-stream',
            $file,
            ArtifactOrigin::Uploaded,
            $user,
            $request->filled('title') ? $request->string('title')->toString() : null,
            $request->enum('kind', ArtifactKind::class),
            $groupId,
        );

        return ApiResponse::created(['artifact' => ArtifactResource::make($artifact)], 'Uploaded.');
    }

    /** Show one with its versions and who it is shared with. */
    public function show(Workspace $workspace, Artifact $artifact, #[CurrentUser] User $user, FindsFileChats $chats): JsonResponse
    {
        $this->authorizeOpen($workspace, $artifact, $user);
        $chat = $artifact->session_id === null ? null : $chats->find($workspace, $user, [$artifact->session_id])[$artifact->session_id] ?? null;

        return ApiResponse::success(['artifact' => ArtifactResource::make($artifact->load(['versions', 'shares.user']))->withChat($chat)]);
    }

    /** Rename it or change its access, for its creator or a manager; applies to every version. */
    public function update(UpdateArtifactRequest $request, Workspace $workspace, Artifact $artifact, #[CurrentUser] User $user, UpdateArtifact $update): JsonResponse
    {
        $this->authorizeChange($workspace, $artifact, $user);

        /** @var array{title?: string, access?: string} $changes */
        $changes = $request->validated();

        return ApiResponse::success(['artifact' => ArtifactResource::make($update->handle($artifact, $changes))], 'Saved.');
    }

    /** Delete the work, every version, for its creator or a manager. */
    public function destroy(Workspace $workspace, Artifact $artifact, #[CurrentUser] User $user, DeleteArtifact $delete): Response
    {
        $this->authorizeChange($workspace, $artifact, $user);

        $delete->handle($artifact);

        return ApiResponse::noContent();
    }

    /** Check the member may open it. */
    private function authorizeOpen(Workspace $workspace, Artifact $artifact, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::ArtifactView]);
        abort_if($artifact->workspace_id !== $workspace->id || ! $artifact->isAccessibleBy($user, $this->canManage($workspace)), 404);
    }

    /** Check the member may change it: its creator, or a manager. */
    private function authorizeChange(Workspace $workspace, Artifact $artifact, User $user): void
    {
        $this->authorizeOpen($workspace, $artifact, $user);
        abort_unless($artifact->created_by === $user->id || $this->canManage($workspace), 403, 'Only its creator or a manager can change this.');
    }

    /** Determine whether the member manages the workspace's files. */
    private function canManage(Workspace $workspace): bool
    {
        return Gate::allows('perform', [$workspace, Permission::ArtifactManage]);
    }
}
