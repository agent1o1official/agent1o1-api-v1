<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Artifacts\ArtifactKind;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Artifacts\ArtifactResource;
use App\Http\Responses\ApiResponse;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Orbit: the finished work Orb made for a member, newest first, by kind or by task, with the task each piece was made for. */
final class OrbitController extends Controller
{
    private const int PER_PAGE = 30;

    /** List it. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(['kind' => ['sometimes', Rule::enum(ArtifactKind::class)], 'task_id' => ['sometimes', 'uuid'], 'search' => ['sometimes', 'string', 'max:120']]);
        $search = $request->string('search')->trim()->toString();

        $work = Artifact::query()
            ->latestVersions()
            ->where('artifacts.workspace_id', $workspace->id)
            // A version the member uploads on top of Orb's work keeps the piece in their Orbit.
            ->whereIn('artifacts.group_id', Artifact::query()->select('group_id')->where('created_by', $user->id)->where('origin', ArtifactOrigin::Made)->where('metadata->made_by', 'orb'))
            ->when($request->filled('kind'), fn (Builder $query): Builder => $query->where('artifacts.kind', $request->string('kind')->toString()))
            ->when($request->filled('task_id'), fn (Builder $query): Builder => $query->where('artifacts.subject_type', TaskSchedules::TARGET)->where('artifacts.subject_id', $request->string('task_id')->toString()))
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('artifacts.title', '%'.addcslashes($search, '\\%_').'%'))
            ->latest('artifacts.created_at')
            ->paginate(self::PER_PAGE);

        $tasks = Task::query()->whereKey($work->getCollection()->where('subject_type', TaskSchedules::TARGET)->pluck('subject_id')->unique()->values()->all())->pluck('title', 'id');

        return ApiResponse::success([
            'work' => $work->getCollection()->map(fn (Artifact $artifact): array => [
                ...ArtifactResource::make($artifact)->resolve($request),
                'task' => $artifact->subject_type === TaskSchedules::TARGET && isset($tasks[$artifact->subject_id]) ? ['id' => $artifact->subject_id, 'title' => $tasks[$artifact->subject_id]] : null,
            ])->all(),
            'meta' => ['current_page' => $work->currentPage(), 'last_page' => $work->lastPage(), 'total' => $work->total()],
        ]);
    }
}
