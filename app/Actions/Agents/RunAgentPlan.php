<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Agents\PlanStatus;
use App\Exceptions\Agents\PlanNotRunnable;
use App\Models\Agents\AgentPlan;
use App\Models\Runtime\Turn;
use App\Services\Agents\Safety\AgentPlans;

/**
 * Tell the agent to carry out the rest of an approved plan now; its steps run without asking again.
 */
final readonly class RunAgentPlan
{
    /**
     * Create a new action instance.
     */
    public function __construct(private AgentPlans $plans, private SendAgentMessage $send) {}

    /**
     * Handle the plan.
     *
     * @throws PlanNotRunnable
     */
    public function handle(AgentPlan $plan): Turn
    {
        $remaining = $this->plans->remaining($plan);

        if ($plan->status !== PlanStatus::Active || $remaining === []) {
            throw new PlanNotRunnable('This plan has nothing left to run.');
        }

        $steps = implode("\n", array_map(fn (array $step, int $number): string => ($number + 1).". {$step['summary']} ({$step['tool']})", $remaining, array_keys($remaining)));

        return $this->send->handle($plan->conversation, "Carry out the plan I approved now, step by step:\n{$steps}\nTell me when it's done.");
    }
}
