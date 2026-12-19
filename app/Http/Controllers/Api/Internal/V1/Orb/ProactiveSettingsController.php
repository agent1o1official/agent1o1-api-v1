<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Tasks\ProactiveTasks;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Switch Orb's own work on or off: the morning brief and check-ins. */
final class ProactiveSettingsController extends Controller
{
    /** Show which are on. */
    public function show(Workspace $workspace, #[CurrentUser] User $user, ProactiveTasks $tasks): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['proactive' => $tasks->state($workspace, $user)]);
    }

    /** Switch them. */
    public function update(Request $request, Workspace $workspace, #[CurrentUser] User $user, ProactiveTasks $tasks): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(array_map(fn (): array => ['sometimes', 'boolean'], ProactiveTasks::SWITCHES));

        foreach (ProactiveTasks::SWITCHES as $key => $preset) {
            if ($request->has($key)) {
                $tasks->switch($workspace, $user, $preset, $request->boolean($key));
            }
        }

        return ApiResponse::success(['proactive' => $tasks->state($workspace, $user)], 'Saved.');
    }
}
