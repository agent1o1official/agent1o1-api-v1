<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Skills\SkillResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillPublishing;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Make an editable copy of a skill, such as one synced from a repository. */
final class SkillCopyController extends Controller
{
    /** Copy it. */
    public function store(Workspace $workspace, Skill $skill, #[CurrentUser] User $user, SkillPublishing $publishing): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);
        abort_if($skill->workspace_id !== $workspace->id || ! $skill->isVisibleTo($user, $workspace), 404);

        return ApiResponse::created(['skill' => SkillResource::make($publishing->copy($skill, $user))], 'Editable copy created.');
    }
}
