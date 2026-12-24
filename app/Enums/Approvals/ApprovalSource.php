<?php

declare(strict_types=1);

namespace App\Enums\Approvals;

use App\Enums\Workspaces\Permission;

/** What asked for an approval. */
enum ApprovalSource: string
{
    case WorkflowStep = 'workflow_step';
    case AgentAction = 'agent_action';
    case OrbAction = 'orb_action';

    /** Get the permission a member needs to decide it. */
    public function permission(): Permission
    {
        return $this === self::WorkflowStep ? Permission::RunTrigger : Permission::AgentApprove;
    }
}
