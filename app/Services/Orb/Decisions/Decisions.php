<?php

declare(strict_types=1);

namespace App\Services\Orb\Decisions;

use App\Actions\Approvals\ResolveApproval;
use App\Actions\Orb\CreateRule;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Orb\RuleEffect;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Exceptions\Orb\RuleRefused;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Orb\Rule;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/** A member's Orb decisions: the ones waiting on them, and deciding one, with Allow once or a rule for next time. */
final readonly class Decisions
{
    public function __construct(
        private ResolveApproval $resolve,
        private CreateRule $createRule,
    ) {}

    /**
     * Get the member's decisions in the workspace: Orb's own, and the agents' actions they may decide.
     *
     * @return Builder<Approval>
     */
    public function for(Workspace $workspace, User $user): Builder
    {
        $decidesForAgents = $workspace->allows($user, ApprovalSource::AgentAction->permission());

        return Approval::query()
            ->where('workspace_id', $workspace->id)
            ->where(fn (Builder $query): Builder => $query
                ->where(fn (Builder $query): Builder => $query->where('source', ApprovalSource::OrbAction)->whereJsonContains('approver_ids', $user->id))
                ->orWhere(fn (Builder $query): Builder => $query->where('source', ApprovalSource::AgentAction)->whereNull('form')->where(fn (Builder $query): Builder => $query
                    ->whereJsonContains('approver_ids', $user->id)
                    ->when($decidesForAgents, fn (Builder $query): Builder => $query->orWhereNull('approver_ids')))));
    }

    /** Determine whether the decision is one of the member's own to make, while they may still use Orb there. */
    public function belongsTo(Approval $approval, Workspace $workspace, User $user): bool
    {
        // Channel buttons reach here without the app's gate, and a removed member's chat stays linked.
        if ($approval->workspace_id !== $workspace->id || ! $workspace->allows($user, Permission::AssistantUse)) {
            return false;
        }

        return match ($approval->source) {
            ApprovalSource::OrbAction => in_array($user->id, $approval->approver_ids ?? [], true),
            ApprovalSource::AgentAction => $approval->form === null && $approval->canBeDecidedBy($user),
            default => false,
        };
    }

    /**
     * Allow the action once, or decline it; allowing can also save a rule for next time, which is skipped with its reason when rules can't cover it.
     *
     * @return array{approval: Approval, rule: ?Rule, rule_error: ?string}
     *
     * @throws ApprovalClosed
     */
    public function decide(Approval $approval, User $user, bool $allow, ?string $note = null, bool $remember = false, string $channel = 'web'): array
    {
        $approval = $this->resolve->handle($approval, $allow, $user, $note, channel: $channel);
        $rule = null;
        $error = null;

        if ($allow && $remember && $approval->source !== ApprovalSource::OrbAction) {
            $error = 'Rules only cover Orb\'s own actions. Set what an agent may do on its own page.';
        } elseif ($allow && $remember) {
            try {
                $rule = $this->savedRule($approval, $user) ?? $this->createRule->handle($user, $approval->workspace, Cast::string($approval->payload['tool'] ?? ''), "{$approval->title} without asking", $approval->destination, $approval->recipients ?? []);
            } catch (RuleRefused $e) {
                $error = $e->getMessage();
            }
        }

        return ['approval' => $approval, 'rule' => $rule, 'rule_error' => $error];
    }

    /** Get the rule an earlier press of the same button saved, so a double tap doesn't leave a second one behind. */
    private function savedRule(Approval $approval, User $user): ?Rule
    {
        return Rule::query()
            ->where('workspace_id', $approval->workspace_id)
            ->where('user_id', $user->id)
            ->where('tool', Cast::string($approval->payload['tool'] ?? ''))
            ->where('effect', RuleEffect::Allow)
            ->where('enabled', true)
            ->where('destination', $approval->destination)
            ->get()
            ->first(fn (Rule $rule): bool => ($rule->recipients ?? []) === ($approval->recipients ?? []));
    }
}
