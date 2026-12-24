<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\DeployAgent;
use App\Actions\Channels\ConnectChannelAccount;
use App\Actions\Channels\DisconnectChannelAccount;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Agents\DeploymentRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\ChatPageRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AccountWarnings;
use App\Services\Agents\ChatPages\ChatPages;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Give an agent a public chat page, change its link and settings, or take it down. */
final class AgentChatPageController extends Controller
{
    public function __construct(private readonly ChatPages $pages) {}

    /** Show the agent's page, or a free link to start one with. */
    public function show(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $page = $this->pages->ofAgent($agent);

        return ApiResponse::success($page instanceof AgentDeployment ? ['page' => $this->present($page)] : ['page' => null, 'suggested_slug' => $this->pages->suggestSlug($agent)]);
    }

    /**
     * Put the agent on a page of its own.
     *
     * @throws DeploymentRefused
     */
    public function store(ChatPageRequest $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user, ConnectChannelAccount $connect, DisconnectChannelAccount $disconnect, DeployAgent $deploy, AccountWarnings $warnings): JsonResponse
    {
        $this->authorizePage($workspace, $agent);

        if ($this->pages->ofAgent($agent) instanceof AgentDeployment) {
            throw new DeploymentRefused("{$agent->name} already has a chat page.");
        }

        $account = $connect->handle($workspace, $user, ChannelKind::Web, $agent->name, ['slug' => $request->slug() ?? $this->pages->suggestSlug($agent)]);

        try {
            $page = $deploy->handle($agent, $account, $user, $request->deployment());
        } catch (DeploymentRefused $refused) {
            $disconnect->handle($account);

            throw $refused;
        }

        $this->pages->configure($account, $request->settings());

        return ApiResponse::created(['page' => $this->present($page->load('channelAccount')), 'warnings' => $warnings->for($agent)], 'The chat page is live.');
    }

    /** Change its link, settings or limits, or pause it. */
    public function update(ChatPageRequest $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        $this->authorizePage($workspace, $agent);
        $page = $this->pages->ofAgent($agent);
        abort_unless($page instanceof AgentDeployment, 404);
        $slug = $request->slug();

        if ($slug !== null) {
            $page->channelAccount->forceFill(['external_id' => $slug])->save();
        }

        $page->update($request->deployment());
        $this->pages->configure($page->channelAccount, $request->settings());

        return ApiResponse::success(['page' => $this->present($page->refresh()->load('channelAccount'))], 'Saved.');
    }

    /** Take it down, with its conversations. */
    public function destroy(Workspace $workspace, Agent $agent, DeployAgent $deploy, DisconnectChannelAccount $disconnect): Response
    {
        $this->authorizePage($workspace, $agent);
        $page = $this->pages->ofAgent($agent);
        abort_unless($page instanceof AgentDeployment, 404);
        $account = $page->channelAccount;
        $deploy->remove($page);
        $disconnect->handle($account);

        return ApiResponse::noContent();
    }

    /** Check the member manages both agents and channels, as for any deployment. */
    private function authorizePage(Workspace $workspace, Agent $agent): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
    }

    /**
     * Show a page to the people who manage it.
     *
     * @return array<string, mixed>
     */
    private function present(AgentDeployment $page): array
    {
        return [
            'deployment_id' => $page->id,
            'slug' => $page->channelAccount->external_id,
            'url' => $this->pages->url($page),
            'status' => $page->status->value,
            'monthly_credit_limit' => $page->monthly_credit_limit,
            'fallback_message' => $page->getAttribute('fallback_message'),
            'settings' => $this->pages->settings($page),
        ];
    }
}
