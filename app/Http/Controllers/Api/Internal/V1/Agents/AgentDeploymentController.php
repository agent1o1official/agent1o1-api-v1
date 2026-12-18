<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\DeployAgent;
use App\Enums\Agents\DeploymentStatus;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Agents\DeploymentRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentDeploymentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AccountWarnings;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Where an agent answers customers: put it on a channel account, change its limits or pause it, and take it off. */
final class AgentDeploymentController extends Controller
{
    /** List an agent's deployments. */
    public function index(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['deployments' => AgentDeploymentResource::collection(AgentDeployment::query()->where('agent_id', $agent->id)->with('channelAccount')->latest()->get())]);
    }

    /**
     * Put the agent on a channel account.
     *
     * @throws DeploymentRefused
     */
    public function store(Request $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user, DeployAgent $deploy, AccountWarnings $warnings): JsonResponse
    {
        $this->authorizeDeploying($workspace);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $validated = $request->validate([
            'channel_account_id' => ['required', 'uuid', Rule::exists('channel_accounts', 'id')->where('workspace_id', $workspace->id)],
            'places' => ['sometimes', 'array', 'max:50'],
            'places.*' => ['string', 'distinct', 'max:255'],
            ...$this->settingsRules(),
        ]);

        /** @var array{monthly_credit_limit?: ?int, idle_minutes?: int, fallback_message?: ?string} $settings */
        $settings = array_diff_key($validated, ['channel_account_id' => true, 'places' => true]);
        $deployment = $deploy->handle($agent, ChannelAccount::query()->findOrFail($request->string('channel_account_id')->toString()), $user, $settings, Cast::strings($validated['places'] ?? []));

        return ApiResponse::created(['deployment' => AgentDeploymentResource::make($deployment->load('channelAccount')), 'warnings' => $warnings->for($agent)], "{$agent->name} now answers this channel.");
    }

    /** Change a deployment's limits, or pause and resume it. */
    public function update(Request $request, Workspace $workspace, AgentDeployment $deployment): JsonResponse
    {
        $this->authorizeDeploying($workspace);
        abort_if($deployment->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $changes */
        $changes = $request->validate([...$this->settingsRules(), 'status' => ['sometimes', Rule::enum(DeploymentStatus::class)]]);
        $deployment->update($changes);

        return ApiResponse::success(['deployment' => AgentDeploymentResource::make($deployment->load('channelAccount'))], 'Saved.');
    }

    /**
     * Take the agent off the channel account.
     *
     * @throws DeploymentRefused
     */
    public function destroy(Workspace $workspace, AgentDeployment $deployment, DeployAgent $deploy): Response
    {
        $this->authorizeDeploying($workspace);
        abort_if($deployment->workspace_id !== $workspace->id, 404);

        $deploy->remove($deployment);

        return ApiResponse::noContent();
    }

    /** Check the member manages both agents and channels. */
    private function authorizeDeploying(Workspace $workspace): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
    }

    /**
     * Get the rules for a deployment's settings.
     *
     * @return array<string, list<string>>
     */
    private function settingsRules(): array
    {
        return [
            'monthly_credit_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'idle_minutes' => ['sometimes', 'integer', 'between:5,43200'],
            'fallback_message' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
