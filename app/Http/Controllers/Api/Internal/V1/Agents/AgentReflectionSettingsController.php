<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentReflectionSettings;
use App\Models\Workspaces\Workspace;
use App\Rules\Triggers\ValidCron;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** When an agent reviews its own conversations. */
final class AgentReflectionSettingsController extends Controller
{
    /** Show the settings. */
    public function show(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['settings' => $this->present(AgentReflectionSettings::query()->firstOrNew(['agent_id' => $agent->id]))]);
    }

    /** Change them. */
    public function update(Request $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $changes */
        $changes = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'cron' => ['sometimes', 'string', new ValidCron],
            'min_conversations' => ['sometimes', 'integer', 'between:1,500'],
            'extra_instructions' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'auto_apply' => ['sometimes', 'boolean'],
            'notify_on_skip' => ['sometimes', 'boolean'],
        ]);

        $settings = AgentReflectionSettings::query()->firstOrNew(['agent_id' => $agent->id]);
        $settings->fill($changes)->save();

        return ApiResponse::success(['settings' => $this->present($settings)], 'Saved.');
    }

    /**
     * Get the settings as shown.
     *
     * @return array<string, mixed>
     */
    private function present(AgentReflectionSettings $settings): array
    {
        return [
            'enabled' => $settings->enabled,
            'cron' => $settings->cron,
            'min_conversations' => $settings->min_conversations,
            'extra_instructions' => $settings->extra_instructions,
            'auto_apply' => $settings->auto_apply,
            'notify_on_skip' => $settings->notify_on_skip,
            'reviewed_until' => $settings->reviewed_until,
            'next_run_at' => $settings->next_run_at,
        ];
    }
}
