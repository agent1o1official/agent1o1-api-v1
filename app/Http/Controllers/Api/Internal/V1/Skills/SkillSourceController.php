<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\SkillSourceRequest;
use App\Http\Requests\Skills\UpdateSkillSourceRequest;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillSources;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, connect, configure and disconnect the GitHub repositories a workspace syncs skills from. */
final class SkillSourceController extends Controller
{
    use ManagesSkillSources;

    public function __construct(
        private readonly SkillSources $sources,
    ) {}

    /** List the repositories, newest first. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        return ApiResponse::success(['sources' => SkillSourceResource::collection($this->sources->ofWorkspace($workspace)->with(['credential:id,name', 'skills.references', 'skills.scripts'])->latest()->get())]);
    }

    /** Connect a repository folder and start syncing it. */
    public function store(SkillSourceRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeSource($workspace);

        return $this->onGitHub(fn (): JsonResponse => ApiResponse::created(['source' => SkillSourceResource::make($this->sources->create($workspace, $user, $request->source())->load('credential:id,name'))], 'Repository connected. Syncing now.'));
    }

    /** Change the account, branch or two-way setting. */
    public function update(UpdateSkillSourceRequest $request, Workspace $workspace, SkillSource $skillSource, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        return $this->onGitHub(function () use ($request, $skillSource, $user): JsonResponse {
            $this->sources->configure($skillSource, $user, $request->settings());

            return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)], 'Sync settings updated.');
        });
    }

    /** Disconnect a repository, keeping its skills as ordinary ones when asked. */
    public function destroy(Request $request, Workspace $workspace, SkillSource $skillSource): Response
    {
        $this->authorizeSource($workspace, $skillSource);

        $this->sources->disconnect($skillSource, $request->boolean('keep_skills'));

        return ApiResponse::noContent();
    }
}
