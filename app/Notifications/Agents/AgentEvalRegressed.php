<?php

declare(strict_types=1);

namespace App\Notifications\Agents;

use App\Enums\Notifications\NotificationType;
use App\Models\Agents\AgentEvalRun;
use App\Notifications\AppNotification;

/** Tell those who manage agents that a new version passes fewer of a suite's cases than before. */
final class AgentEvalRegressed extends AppNotification
{
    public function __construct(AgentEvalRun $run)
    {
        $version = $run->version?->version;

        parent::__construct(
            type: NotificationType::AgentEvalRegressed,
            title: "{$run->agent->name}".($version === null ? '' : " v{$version}")." passes fewer cases of \"{$run->suite->name}\"",
            body: "{$run->passed} of {$run->total} cases passed.",
            data: ['agent_id' => $run->agent_id, 'suite_id' => $run->suite_id, 'eval_run_id' => $run->id],
            workspaceId: $run->workspace_id,
        );
    }
}
