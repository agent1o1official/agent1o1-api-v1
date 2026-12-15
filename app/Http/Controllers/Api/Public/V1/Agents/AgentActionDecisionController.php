<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Agents;

use App\Actions\Approvals\ResolveApproval;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Agents\PublicAgentActionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Approvals\Approval;
use App\Models\Runtime\ToolCall;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Decide the actions an agent is waiting on over the public API; the key is the authority, except where named people must decide. */
final class AgentActionDecisionController extends PublicController
{
    /** Approve or reject them; nothing is decided unless all of them can be. */
    public function store(Request $request, Agent $agent, AgentConversation $session, ResolveApproval $resolve): JsonResponse
    {
        $this->authorizeSession($request, $agent, $session);
        $request->validate([
            'decisions' => ['required', 'array', 'min:1', 'max:100'],
            'decisions.*.action_id' => ['required', 'uuid', 'distinct'],
            'decisions.*.decision' => ['required', Rule::in(['approve', 'reject'])],
            'decisions.*.note' => ['nullable', 'string', 'max:1000'],
        ]);
        $decisions = Cast::rows($request->input('decisions'));
        $ids = array_column($decisions, 'action_id');
        $actions = ToolCall::query()->with('approval')->where('session_id', $session->runtime_session_id)->whereNotNull('approval_id')->whereKey($ids)->get()->keyBy('id');

        abort_if($actions->count() !== count($ids), 404);
        abort_if($actions->contains(fn (ToolCall $action): bool => ($action->approval->approver_ids ?? []) !== []), 403, 'Only the people named for this action can decide it, in the app.');
        abort_if($actions->contains(fn (ToolCall $action): bool => $action->approval?->isOpen() !== true), 409, 'One of these actions is no longer waiting for a decision.');

        foreach ($decisions as $decision) {
            $approval = $actions->get(Cast::string($decision['action_id']))?->approval;

            if ($approval instanceof Approval) {
                $resolve->handle($approval, $decision['decision'] === 'approve', note: is_string($decision['note'] ?? null) ? $decision['note'] : null, channel: 'api');
            }
        }

        return ApiResponse::success(['actions' => PublicAgentActionResource::collection(ToolCall::query()->with('approval')->whereKey($ids)->oldest()->oldest('id')->get())], 'Decisions recorded.');
    }
}
