<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Memory;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** What Orb remembers about a member: see it, or forget one thing. */
final class MemoryController extends Controller
{
    private const int LIMIT = 500;

    /** List it, newest first. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        $memories = $this->own($workspace, $user)->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (Memory $memory): array => ['id' => $memory->id, 'key' => $memory->key, 'value' => $memory->value, 'type' => $memory->type, 'updated_at' => $memory->updated_at]);

        return ApiResponse::success(['memories' => $memories]);
    }

    /** Forget one thing. */
    public function destroy(Workspace $workspace, Memory $memory, #[CurrentUser] User $user): Response
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_unless($this->own($workspace, $user)->whereKey($memory->id)->exists(), 404);

        $memory->delete();

        return ApiResponse::noContent();
    }

    /**
     * Get the member's own Orb memories in the workspace.
     *
     * @return Builder<Memory>
     */
    private function own(Workspace $workspace, User $user): Builder
    {
        return Memory::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->where('scope', "orb:{$workspace->id}");
    }
}
