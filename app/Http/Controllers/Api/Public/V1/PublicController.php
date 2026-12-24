<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1;

use App\Enums\Agents\ConversationSource;
use App\Http\Controllers\Controller;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\ApiKey;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;

/** Share how public API controllers find whose workspace a call is for: the one its key belongs to. */
abstract class PublicController extends Controller
{
    /** Get the workspace of the key the request carries. */
    protected function workspace(Request $request): Workspace
    {
        $apiKey = $request->attributes->get('api_key');

        abort_unless($apiKey instanceof ApiKey, 401);

        return $apiKey->workspace;
    }

    /** Check a workflow is the workspace's own, and not one made for a loop step. */
    protected function authorizeWorkflow(Request $request, Workflow $workflow): void
    {
        abort_if($workflow->workspace_id !== $this->workspace($request)->id || $workflow->is_internal, 404);
    }

    /** Check a session is this agent's, and was started over the API. */
    protected function authorizeSession(Request $request, Agent $agent, AgentConversation $session): void
    {
        abort_if($agent->workspace_id !== $this->workspace($request)->id || $session->agent_id !== $agent->id || $session->source !== ConversationSource::Api, 404);
    }
}
