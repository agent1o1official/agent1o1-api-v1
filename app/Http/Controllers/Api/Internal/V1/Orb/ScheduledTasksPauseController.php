<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** The off switch: pause all of a member's scheduled tasks, or resume them. */
final class ScheduledTasksPauseController extends Controller
{
    /** Pause them all. */
    public function store(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        return $this->set($workspace, $user, paused: true);
    }

    /** Resume them. */
    public function destroy(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        return $this->set($workspace, $user, paused: false);
    }

    /** Save the switch. */
    private function set(Workspace $workspace, User $user, bool $paused): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        OrbSettings::query()->updateOrCreate(
            ['workspace_id' => $workspace->id, 'user_id' => $user->id],
            ['schedules_paused_at' => $paused ? now() : null],
        );

        return ApiResponse::success(['schedules_paused' => $paused], $paused ? 'Scheduled tasks paused.' : 'Scheduled tasks resumed.');
    }
}
