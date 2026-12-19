<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Billing\PlanLimit;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Agents\Agent;
use App\Services\Billing\PlanLimits;

/**
 * Bring an agent back from the trash, within the plan.
 */
final readonly class RestoreAgent
{
    /**
     * Create a new action instance.
     */
    public function __construct(private PlanLimits $limits) {}

    /**
     * Restore it.
     *
     * @throws PlanLimitExceeded
     */
    public function handle(Agent $agent): Agent
    {
        $this->limits->assertCanCreate($agent->workspace, PlanLimit::Agents);

        $agent->restore();

        return $agent;
    }
}
