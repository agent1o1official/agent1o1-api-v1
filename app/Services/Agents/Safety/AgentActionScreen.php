<?php

declare(strict_types=1);

namespace App\Services\Agents\Safety;

use App\Ai\Tools\Runtime\NodeTool;
use App\Data\Agents\AgentDefinition;
use App\Data\Runtime\ActionVerdict;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Runtime\Screening;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Enums\Workspaces\Role;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentPolicy;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Models\Workspaces\WorkspaceMember;
use App\Services\Agents\Trust\AgentTrust;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Decide what happens to a call an agent makes: run it, ask, refuse it, or only simulate it.
 *
 * The tool's own rule or trust replaces what the agent's mode would say, but
 * never gets past the workspace's freest mode. The tool's limit, a tool that
 * keeps failing, and the workspace's guardrails can only make it stricter.
 * In a test run, what would run or ask is simulated instead.
 */
final readonly class AgentActionScreen
{
    private const int MAX_FAILURES_PER_TURN = 3;

    public function __construct(
        private AgentTrust $trust,
        private RuleConditions $conditions,
        private ActionReviewer $reviewer,
        private AgentPlans $plans,
    ) {}

    /**
     * Screen a call; null lets a read run.
     *
     * @param  ?array<string, mixed>  $rule  the tool's own rule
     * @param  array<string, mixed>  $arguments
     */
    public function screen(AgentDefinition $agent, Session $session, string $model, string $tool, ?array $rule, array $arguments, ActionEffect $effect, bool $testing): ?ActionVerdict
    {
        $policy = AgentPolicy::for($session->workspace_id);
        $mode = $this->mode($agent, $policy);
        $reads = $effect === ActionEffect::Read;

        if (! $reads && $mode === AgentAutonomy::ReadOnly) {
            return new ActionVerdict(Screening::Refuse, 'this agent is read-only');
        }

        $verdict = $this->ruled($agent, $tool, $rule ?? [], $arguments);

        if (! $verdict instanceof ActionVerdict) {
            $verdict = $reads ? new ActionVerdict(Screening::Allow) : $this->byMode($mode, $policy, $agent, $session, $model, $tool, $arguments, $effect);
        } elseif (! $reads && $verdict->screening === Screening::Allow && $policy->max_autonomy !== null && $policy->max_autonomy !== AgentAutonomy::Autopilot) {
            $verdict = $this->byMode($policy->max_autonomy, $policy, $agent, $session, $model, $tool, $arguments, $effect);
        }

        foreach ([$this->limited($agent, $tool, $rule ?? []), $this->failing($session, $tool), ...$this->guarded($policy, $tool, $arguments, $effect)] as $stricter) {
            $verdict = $stricter instanceof ActionVerdict && $this->rank($stricter->screening) > $this->rank($verdict->screening) ? $stricter : $verdict;
        }

        if ($reads && $verdict->screening === Screening::Allow) {
            return null;
        }

        if ($testing && ! $reads && in_array($verdict->screening, [Screening::Allow, Screening::Ask], true)) {
            return new ActionVerdict(Screening::Simulate);
        }

        $minutes = $policy->approval_expires_minutes ?? config()->integer('agents.approval_expires_minutes');

        $asks = $verdict->screening === Screening::Ask;

        return new ActionVerdict($verdict->screening, $verdict->reason, expiresAt: $asks && $minutes > 0 ? now()->addMinutes($minutes) : null, approverIds: $asks ? $this->approvers($session->workspace_id, $rule ?? []) : []);
    }

    /**
     * Get the members the tool's rule names to decide, by user or by role.
     *
     * @param  array<string, mixed>  $rule
     *
     * @return list<string>
     */
    private function approvers(string $workspaceId, array $rule): array
    {
        $named = Cast::strings($rule['approvers'] ?? []);

        if ($named === []) {
            return [];
        }

        $users = [];
        $roles = [];

        foreach ($named as $approver) {
            [$kind, $value] = array_pad(explode(':', $approver, 2), 2, '');

            if ($kind === 'user') {
                $users[] = $value;
            } elseif (Role::tryFrom($value) instanceof Role) {
                $roles[] = $value;
            }
        }

        return Cast::strings(WorkspaceMember::query()
            ->where('workspace_id', $workspaceId)
            ->where(fn (Builder $query): Builder => $query->whereIn('user_id', $users)->orWhereIn('role', $roles))
            ->pluck('user_id')
            ->unique()
            ->values()
            ->all());
    }

    /** Get the mode an agent really acts in: its own, unless the workspace holds it to a stricter one. */
    public function mode(AgentDefinition $agent, AgentPolicy $policy): AgentAutonomy
    {
        return $policy->max_autonomy !== null && $policy->max_autonomy->rank() < $agent->autonomy->rank() ? $policy->max_autonomy : $agent->autonomy;
    }

    /**
     * Read the tool's own rule: its first condition that matches, else its mode, else trust.
     *
     * @param  array<string, mixed>  $rule
     * @param  array<string, mixed>  $arguments
     */
    private function ruled(AgentDefinition $agent, string $tool, array $rule, array $arguments): ?ActionVerdict
    {
        foreach (Cast::rows($rule['conditions'] ?? []) as $condition) {
            if ($this->conditions->matches($condition, $arguments)) {
                return $this->verdict($condition['then'] ?? null, 'a rule on this tool covers it');
            }
        }

        return $this->verdict($rule['mode'] ?? null, 'that is how this tool is set')
            ?? ($this->trust->allows($agent->agentId, $tool) ? new ActionVerdict(Screening::Allow, 'a person trusted this agent to run it without asking') : null);
    }

    /**
     * Decide a change by the mode alone.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function byMode(AgentAutonomy $mode, AgentPolicy $policy, AgentDefinition $agent, Session $session, string $model, string $tool, array $arguments, ActionEffect $effect): ActionVerdict
    {
        return match ($mode) {
            AgentAutonomy::ReadOnly => new ActionVerdict(Screening::Refuse, 'this agent is read-only'),
            AgentAutonomy::Ask => new ActionVerdict(Screening::Ask),
            AgentAutonomy::Plan => $this->byPlan($session, $tool, $arguments),
            AgentAutonomy::Smart => $effect === ActionEffect::Destructive ? new ActionVerdict(Screening::Ask, "It can't be undone.") : $this->byReview($agent, $session, $model, $tool, $arguments),
            AgentAutonomy::Autopilot => new ActionVerdict($effect === ActionEffect::Destructive && ! $policy->allow_destructive_on_autopilot ? Screening::Ask : Screening::Allow),
        };
    }

    /**
     * Let a step of the approved plan run; anything else asks, and without a plan nothing changes.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function byPlan(Session $session, string $tool, array $arguments): ActionVerdict
    {
        $conversationId = (string) $session->host_id;

        if (! AgentConversation::query()->whereKey($conversationId)->exists()) {
            return new ActionVerdict(Screening::Ask);
        }

        if (! $this->plans->hasPlan($conversationId)) {
            return new ActionVerdict(Screening::Hold, 'propose a plan with submit_plan first, and wait for it to be approved');
        }

        $step = $this->plans->take($conversationId, $tool, $arguments);

        return $step === null ? new ActionVerdict(Screening::Ask, "It isn't part of the plan you approved.") : new ActionVerdict(Screening::Allow, $step);
    }

    /**
     * Let the reviewer decide whether it is safe to run.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function byReview(AgentDefinition $agent, Session $session, string $model, string $tool, array $arguments): ActionVerdict
    {
        $review = $this->reviewer->review($agent, $session, $model, $tool, $arguments);

        return new ActionVerdict($review['safe'] ? Screening::Allow : Screening::Ask, $review['reason']);
    }

    /**
     * Hold a tool to the most runs its rule allows, across the agent's conversations.
     *
     * @param  array<string, mixed>  $rule
     */
    private function limited(AgentDefinition $agent, string $tool, array $rule): ?ActionVerdict
    {
        $limit = Cast::array($rule['limit'] ?? []);
        $max = Cast::int($limit['max'] ?? 0);

        if ($max < 1) {
            return null;
        }

        $per = Cast::string($limit['per'] ?? 'hour');
        $since = match ($per) {
            'minute' => now()->subMinute(),
            'day' => now()->subDay(),
            default => now()->subHour(),
        };
        $ran = ToolCall::query()->whereIn('session_id', $this->trust->sessions($agent->agentId))->where('tool', $tool)->whereIn('status', [ToolCallStatus::Succeeded, ToolCallStatus::Failed])->where('created_at', '>=', $since)->count();

        return $ran < $max ? null : $this->verdict($limit['then'] ?? 'ask', "it already ran {$ran} times in the last {$per}");
    }

    /** Stop a tool that keeps failing in this turn, so the model explains instead of trying forever. */
    private function failing(Session $session, string $tool): ?ActionVerdict
    {
        $turnId = $session->turns()->where('status', TurnStatus::Running)->value('id');
        $failures = $turnId === null ? 0 : ToolCall::query()->where('turn_id', $turnId)->where('tool', $tool)
            ->where(fn (Builder $query): Builder => $query->where('status', ToolCallStatus::Failed)->orWhere(fn (Builder $query): Builder => $query->where('status', ToolCallStatus::Succeeded)->whereLike('result', NodeTool::FAILED.'%')))
            ->count();

        return $failures < self::MAX_FAILURES_PER_TURN ? null : new ActionVerdict(Screening::Hold, "this tool already failed {$failures} times. Stop calling it and say what went wrong");
    }

    /**
     * Get what each of the workspace's guardrails that covers the call says.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return list<ActionVerdict>
     */
    private function guarded(AgentPolicy $policy, string $tool, array $arguments, ActionEffect $effect): array
    {
        $verdicts = [];

        foreach ($policy->guardrails ?? [] as $guardrail) {
            $tools = Cast::strings(is_array($guardrail['tools'] ?? null) ? $guardrail['tools'] : []);
            $effects = Cast::strings(is_array($guardrail['effects'] ?? null) ? $guardrail['effects'] : []);
            $covers = ($tools === [] || Str::is($tools, $tool))
                && ($effects === [] ? ($tools !== [] || $effect !== ActionEffect::Read) : in_array($effect->value, $effects, true))
                && array_all(Cast::rows($guardrail['conditions'] ?? []), fn (array $condition): bool => $this->conditions->matches($condition, $arguments));

            $verdict = $covers ? $this->verdict($guardrail['then'] ?? null, Cast::string($guardrail['name'] ?? '') ?: 'a workspace rule covers it') : null;
            $verdicts = $verdict instanceof ActionVerdict ? [...$verdicts, $verdict] : $verdicts;
        }

        return $verdicts;
    }

    /** Read an allow, ask or deny from a rule. */
    private function verdict(mixed $then, string $reason): ?ActionVerdict
    {
        return match ($then) {
            'allow' => new ActionVerdict(Screening::Allow, $reason),
            'ask' => new ActionVerdict(Screening::Ask, $reason),
            'deny' => new ActionVerdict(Screening::Refuse, $reason),
            default => null,
        };
    }

    /** Order the verdicts from freest to strictest. */
    private function rank(Screening $screening): int
    {
        return match ($screening) {
            Screening::Allow => 0,
            Screening::Simulate, Screening::Ask => 1,
            Screening::Hold => 2,
            Screening::Refuse => 3,
        };
    }
}
