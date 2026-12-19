<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Data\Integrations\NodeDescriptor;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Database\Eloquent\Builder;

/** Say which of an agent's app steps won't work for everyone it will talk with: ones on someone's personal account, or with no shared account to fall back on. */
final readonly class AccountWarnings
{
    public function __construct(private NodeRegistry $nodes) {}

    /**
     * Get them, one per step.
     *
     * @return list<array{tool_id: string, step: string, message: string}>
     */
    public function for(Agent $agent): array
    {
        $warnings = [];

        foreach ($agent->tools()->where('kind', AgentToolKind::Node)->get() as $tool) {
            $step = $this->nodes->descriptor($tool->ref);

            if (! $step instanceof NodeDescriptor || ! $step->requiresConnector) {
                continue;
            }

            $message = $this->check($agent, $tool, $step);

            if ($message !== null) {
                $warnings[] = ['tool_id' => $tool->id, 'step' => $step->name, 'message' => $message];
            }
        }

        return $warnings;
    }

    /** Check one step's account. */
    private function check(Agent $agent, AgentTool $tool, NodeDescriptor $step): ?string
    {
        $accounts = ConnectorCredential::query()->where('workspace_id', $agent->workspace_id);
        $pinned = $tool->config['credential_id'] ?? null;

        if (is_string($pinned) && $pinned !== '') {
            $account = $accounts->find($pinned);

            return match (true) {
                ! $account instanceof ConnectorCredential => "\"{$step->name}\" uses an account that was disconnected. Pick another.",
                $account->scope === ConnectorCredentialScope::Personal => "\"{$step->name}\" uses ".(User::query()->find($account->created_by)->name ?? 'someone').'\'s personal account, so it only works when they chat with the agent. Pick a team account for customers and teammates.',
                default => null,
            };
        }

        $hasShared = $accounts->where('scope', ConnectorCredentialScope::Team)->whereHas('connector', fn (Builder $connector): Builder => $connector->where('key', $step->category))->exists();

        return $hasShared ? null : "\"{$step->name}\" has no team account to use, so it fails for customers, and for teammates who haven't connected their own.";
    }
}
