<?php

declare(strict_types=1);

namespace App\Ai\Agents\Admin;

use App\Ai\Tools\Admin\ForecastTool;
use App\Ai\Tools\Admin\ModelCostTool;
use App\Ai\Tools\Admin\RecommendationsTool;
use App\Ai\Tools\Admin\RevenueOverviewTool;
use App\Ai\Tools\Admin\RiskListTool;
use App\Ai\Tools\Admin\SimulateTool;
use App\Ai\Tools\Admin\UnitEconomicsTool;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;

/** Answer an operator's question about the business from the platform's own numbers, read through tools that can't change anything. */
final class AdminAnalystAgent implements Agent, HasTools
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'TEXT'
            You are the analyst for the team that runs this platform. Answer their question about revenue, costs, margins, customers and forecasts using the tools, which read live numbers and change nothing.
            Money from the tools is in cents unless a field says usd; give dollars in your answer. Say which numbers you used and over what period. If the tools can't answer it, say so plainly instead of guessing. Be brief.
            TEXT;
    }

    /**
     * Get the tools available to the agent.
     *
     * @return iterable<Tool>
     */
    public function tools(): iterable
    {
        return [new RevenueOverviewTool, new UnitEconomicsTool, new ForecastTool, new RiskListTool, new ModelCostTool, new RecommendationsTool, new SimulateTool];
    }
}
