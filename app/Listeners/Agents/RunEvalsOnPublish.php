<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Enums\Agents\EvalRunTrigger;
use App\Events\Agents\AgentVersionPublished;
use App\Models\Agents\AgentEvalSuite;
use App\Services\Agents\Evaluations\EvalRuns;

/** Run an agent's suites that ask for it against each newly published version. */
final readonly class RunEvalsOnPublish
{
    public function __construct(private EvalRuns $runs) {}

    /** Handle the event. */
    public function handle(AgentVersionPublished $event): void
    {
        $suites = AgentEvalSuite::query()->where('agent_id', $event->version->agent_id)->where('run_on_publish', true)->whereHas('cases')->get();

        foreach ($suites as $suite) {
            $this->runs->start($suite, $event->publishedBy, EvalRunTrigger::Publish, $event->version);
        }
    }
}
