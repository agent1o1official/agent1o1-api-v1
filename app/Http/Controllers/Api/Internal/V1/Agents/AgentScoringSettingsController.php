<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\ScoringSettingsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentScoringSettings;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** What an agent's conversations are scored on. */
final class AgentScoringSettingsController extends Controller
{
    /** Show the settings. */
    public function show(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['settings' => $this->present(AgentScoringSettings::query()->firstOrNew(['agent_id' => $agent->id]))]);
    }

    /** Change them. */
    public function update(ScoringSettingsRequest $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $settings = AgentScoringSettings::query()->firstOrNew(['agent_id' => $agent->id]);
        $settings->fill($request->changes())->save();

        return ApiResponse::success(['settings' => $this->present($settings)], 'Saved.');
    }

    /**
     * Get the settings as shown.
     *
     * @return array<string, mixed>
     */
    private function present(AgentScoringSettings $settings): array
    {
        return ['enabled' => $settings->enabled, 'criteria' => $settings->criteria ?? [], 'tags' => $settings->tags ?? [], 'data_points' => $settings->data_points ?? [], 'sentiment_affects_grade' => $settings->sentiment_affects_grade, 'sentiment_enabled' => $settings->sentiment_enabled, 'sentiment_guidance' => $settings->sentiment_guidance, 'model_catalog_id' => $settings->model_catalog_id];
    }
}
