<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Agents\PlanStatus;
use App\Exceptions\Agents\PlanNotRunnable;
use App\Models\Agents\AgentPlan;
use App\Services\Agents\Safety\AgentPlans;

/**
 * Skip one step of an approved plan, so the agent can't take it.
 */
final readonly class SkipPlanStep
{
    /**
     * Create a new action instance.
     */
    public function __construct(private AgentPlans $plans) {}

    /**
     * Handle the step.
     *
     * @throws PlanNotRunnable
     */
    public function handle(AgentPlan $plan, int $index): AgentPlan
    {
        if ($plan->status !== PlanStatus::Active || ! isset($plan->steps[$index]) || $plan->steps[$index]['done']) {
            throw new PlanNotRunnable('That step has already run or was skipped.');
        }

        return $this->plans->skip($plan, $index);
    }
}
